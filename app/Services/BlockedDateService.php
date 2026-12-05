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

        // Bookings already OVERWRITTEN in the covered range are closed too, so undoing
        // their overwrite later cannot bring them back on a suspended day.
        $oSql = "UPDATE reservations SET status = 'CANCELLED', cancelled_by = ?, cancel_reason = ?
                  WHERE status = 'OVERWRITTEN' AND reservation_date = ?";
        $oParams = [$user->id, 'Class suspension: ' . $b['name'], $b['blocked_date']];
        if ($b['room_id'] !== null) {
            $oSql .= ' AND room_id = ?';
            $oParams[] = $b['room_id'];
        }
        if ($b['start_time'] !== null) {
            $oSql .= ' AND end_time > ?';
            $oParams[] = $b['start_time'];
        }
        $db->execute($oSql, $oParams);
        // Nobody can get a suspended slot from the queue: close those entries and tell them.
        $qSql = "SELECT id, user_id FROM reservation_queue WHERE queue_date = ? AND status = 'WAITING'";
        $qParams = [$b['blocked_date']];
        if ($b['room_id'] !== null) {
            $qSql .= ' AND room_id = ?';
            $qParams[] = $b['room_id'];
        }
        if ($b['start_time'] !== null) {
            $qSql .= ' AND end_time > ?';
            $qParams[] = $b['start_time'];
        }
        $waiting = $db->fetchAll($qSql, $qParams);
        foreach ($waiting as $q) {
            $db->execute("UPDATE reservation_queue SET status = 'CANCELLED' WHERE id = ?", [$q['id']]);
        }
        NotificationService::notifyMany(array_column($waiting, 'user_id'), 'SUSPENSION', 'Queue closed: ' . $b['name'],
            "Classes are suspended on {$b['blocked_date']}, so the room you were waiting for will not free up.");

        // Students and teachers of the classes it really hits (that room / that time).
        $classes = array_filter(
            OccupancyService::classesOn($b['blocked_date']),
            static fn ($c) => OccupancyService::blockFor([$b], $c['room']['id'] ?? ($c['original']['room']['id'] ?? null), $c['end_time']) !== null
        );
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
