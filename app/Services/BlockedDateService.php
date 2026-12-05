<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;

/**
 * Holidays, admin blocks and class suspensions (CLAUDE.md §4.6).
 *
 * A SUSPENSION cancels the bookings it covers and notifies their holders and
 * the students of the classes that day. Holidays from Nager.Date are synced by
 * the leader's HolidayAdapter (INTEGRATION) into this same table (source NAGER);
 * booking keeps working when the API is down because the copy is local.
 */
final class BlockedDateService
{
    public static function create(User $user, array $data): array
    {
        return Database::getInstance()->transaction(function (Database $db) use ($user, $data) {
            $id = $db->insert(
                "INSERT INTO blocked_dates (blocked_date, type, source, name, note, room_id, start_time, created_by)
                 VALUES (?, ?, 'MANUAL', ?, ?, ?, ?, ?)",
                [$data['blocked_date'], $data['type'], $data['name'], $data['note'] ?? null, $data['room_id'] ?? null, $data['start_time'] ?? null, $user->id]
            );
            $cancelled = $data['type'] === 'SUSPENSION' ? self::applySuspension($user, $id) : 0;
            AuditLogger::log(AuditLogger::BLOCKED_DATE, 'blocked_date', $id, ['type' => $data['type'], 'date' => $data['blocked_date'], 'cancelled' => $cancelled]);
            $row = $db->fetch('SELECT * FROM blocked_dates WHERE id = ?', [$id]);
            $row['cancelled_bookings'] = $cancelled;
            return $row;
        });
    }

    /** Hide (never really delete). Bookings cancelled by a suspension stay cancelled. */
    public static function hide(int $id): void
    {
        $db = Database::getInstance();
        $db->fetch('SELECT id FROM blocked_dates WHERE id = ? AND deleted_at IS NULL', [$id]) ?? throw HttpException::notFound('Blocked date');
        $db->execute('UPDATE blocked_dates SET deleted_at = NOW() WHERE id = ?', [$id]);
        AuditLogger::log(AuditLogger::BLOCKED_DATE, 'blocked_date', $id, ['hidden' => true]);
    }

    /** Cancel covered bookings and tell everyone affected. Returns how many were cancelled. */
    private static function applySuspension(User $user, int $blockId): int
    {
        $db = Database::getInstance();
        $b = $db->fetch('SELECT * FROM blocked_dates WHERE id = ?', [$blockId]);
        $sql = "SELECT id, requested_by FROM reservations WHERE reservation_date = ? AND status IN ('PENDING','APPROVED')";
        $params = [$b['blocked_date']];
        if ($b['room_id'] !== null) {
            $sql .= ' AND room_id = ?';
            $params[] = $b['room_id'];
        }
        if ($b['start_time'] !== null) {
            $sql .= ' AND end_time > ?';
            $params[] = $b['start_time'];
        }
        $rows = $db->fetchAll($sql, $params);
        foreach ($rows as $r) {
            $db->execute("UPDATE reservations SET status = 'CANCELLED', cancelled_by = ?, cancel_reason = ? WHERE id = ?", [$user->id, 'Class suspension: ' . $b['name'], $r['id']]);
        }
        NotificationService::notifyMany(array_column($rows, 'requested_by'), 'SUSPENSION', 'Booking cancelled: ' . $b['name'],
            "Classes are suspended on {$b['blocked_date']}" . ($b['start_time'] ? ' from ' . substr($b['start_time'], 0, 5) : '') . '.');

        // Students and teachers with classes that day.
        $classes = OccupancyService::classesOn($b['blocked_date']);
        $offerings = array_unique(array_column($classes, 'offering_id'));
        $people = array_filter(array_column($classes, 'teacher_id'));
        if ($offerings !== []) {
            $in = implode(',', array_map('intval', $offerings));
            $people = array_merge($people, array_column($db->fetchAll("SELECT DISTINCT student_id FROM enrollments WHERE status = 'ACTIVE' AND offering_id IN ($in)"), 'student_id'));
        }
        NotificationService::notifyMany($people, 'SUSPENSION', 'Class suspension: ' . $b['name'],
            "No classes on {$b['blocked_date']}" . ($b['start_time'] ? ' from ' . substr($b['start_time'], 0, 5) : '') . '.');
        // INTEGRATION: Observer -> MailAdapter (Brevo) emails the same people.
        return count($rows);
    }
}
