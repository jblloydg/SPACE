<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Models\MeetingSlot;
use DateTimeImmutable;

/**
 * One-date changes to a class, made by its teacher:
 *   release()  no class that day — anonymous; NO notification (CLAUDE.md §4.7)
 *   change()   MOVED (other room/time) or ONLINE (+ Google Meet link) that day;
 *              the class's students are notified (objective 6)
 * A release or ONLINE frees the room, so the queue is checked right away.
 */
final class SlotService
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    public static function release(User $user, int $slotId, string $date, ?string $reason): array
    {
        $slot = self::slotForTeacher($user, $slotId, $date);
        return self::db()->transaction(function (Database $db) use ($user, $slot, $date, $reason) {
            if ($slot['room_id'] !== null) {
                $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$slot['room_id']]);
            }
            if ($db->fetchValue('SELECT 1 FROM slot_releases WHERE meeting_slot_id = ? AND release_date = ?', [$slot['id'], $date])) {
                throw HttpException::conflict('This class is already released for that date.', 'ALREADY_RELEASED');
            }
            $db->execute('DELETE FROM slot_changes WHERE meeting_slot_id = ? AND change_date = ?', [$slot['id'], $date]); // released wins
            $id = $db->insert(
                'INSERT INTO slot_releases (meeting_slot_id, release_date, reason, released_by) VALUES (?, ?, ?, ?)',
                [$slot['id'], $date, $reason, $user->id]
            );
            AuditLogger::log(AuditLogger::SLOT_RELEASE, 'slot_release', $id, ['meeting_slot_id' => (int) $slot['id'], 'date' => $date]);
            // No notification (anonymous release). The freed room goes to the queue.
            if ($slot['room_id'] !== null) {
                QueueService::promote((int) $slot['room_id'], $date);
            }
            return ['id' => $id, 'meeting_slot_id' => (int) $slot['id'], 'release_date' => $date, 'note' => "There's no class in this hour."];
        });
    }

    /** Take a release back, only if the room is still free at that time. */
    public static function unrelease(User $user, int $slotId, string $date): void
    {
        $slot = self::slotForTeacher($user, $slotId, $date);
        self::db()->transaction(function (Database $db) use ($slot, $date) {
            $rel = $db->fetch('SELECT * FROM slot_releases WHERE meeting_slot_id = ? AND release_date = ?', [$slot['id'], $date])
                ?? throw HttpException::notFound('Release');
            if ($slot['room_id'] !== null) {
                $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$slot['room_id']]);
                $taken = OccupancyService::reservationsIn((int) $slot['room_id'], $date, substr($slot['start_time'], 0, 5), substr($slot['end_time'], 0, 5));
                if ($taken !== []) {
                    throw HttpException::conflict('Someone already booked the room in that hour, so the release cannot be taken back.', 'ROOM_TAKEN');
                }
            }
            $db->execute('DELETE FROM slot_releases WHERE id = ?', [$rel['id']]);
            AuditLogger::log(AuditLogger::SLOT_RELEASE_UNDO, 'slot_release', (int) $rel['id'], ['meeting_slot_id' => (int) $slot['id'], 'date' => $date]);
        });
    }

    /**
     * MOVED: {date, change_type:"MOVED", room_id?, start_time?, end_time?, reason?}
     * ONLINE: {date, change_type:"ONLINE", meet_link?, reason?}
     */
    public static function change(User $user, int $slotId, array $data): array
    {
        $slot = self::slotForTeacher($user, $slotId, $data['date']);
        $type = $data['change_type'];
        $start = substr($data['start_time'] ?? $slot['start_time'], 0, 5);
        $end = substr($data['end_time'] ?? $slot['end_time'], 0, 5);
        $roomId = $type === 'MOVED' ? (int) ($data['room_id'] ?? $slot['room_id']) : null;
        if ($type === 'MOVED') {
            TimeGrid::assertRange($start, $end);
            if (empty($data['room_id']) && empty($data['start_time']) && empty($data['end_time'])) {
                throw new ValidationException(['room_id' => ['Give a new room and/or a new time for the moved class.']]);
            }
        }

        return self::db()->transaction(function (Database $db) use ($user, $slot, $data, $type, $start, $end, $roomId) {
            $date = $data['date'];
            if ($db->fetchValue('SELECT 1 FROM slot_releases WHERE meeting_slot_id = ? AND release_date = ?', [$slot['id'], $date])) {
                throw HttpException::conflict('This class is released that day. Take the release back first.', 'RELEASED');
            }
            if ($type === 'MOVED') {
                $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$roomId]);
                $conflicts = array_filter(
                    OccupancyService::roomConflicts($roomId, $date, $start, $end),
                    static fn ($c) => !($c['kind'] === 'CLASS' && $c['id'] === (int) $slot['id'])
                );
                if ($conflicts !== []) {
                    throw HttpException::conflict('That room is not free at that time.', 'BOOKING_CONFLICT', ['conflicts' => array_values($conflicts)]);
                }
            } elseif ($slot['room_id'] !== null) {
                $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$slot['room_id']]);
            }

            $db->execute('DELETE FROM slot_changes WHERE meeting_slot_id = ? AND change_date = ?', [$slot['id'], $date]);
            $id = $db->insert(
                'INSERT INTO slot_changes (meeting_slot_id, change_date, change_type, new_room_id, new_start_time, new_end_time, meet_link, reason, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$slot['id'], $date, $type,
                 $type === 'MOVED' && (int) $roomId !== (int) $slot['room_id'] ? $roomId : null,
                 $type === 'MOVED' && $start !== substr($slot['start_time'], 0, 5) ? $start : null,
                 $type === 'MOVED' && $end !== substr($slot['end_time'], 0, 5) ? $end : null,
                 $type === 'ONLINE' ? ($data['meet_link'] ?? null) : null,
                 $data['reason'] ?? null, $user->id]
            );
            AuditLogger::log(AuditLogger::SLOT_CHANGE, 'slot_change', $id, ['meeting_slot_id' => (int) $slot['id'], 'date' => $date, 'type' => $type]);

            // Tell the class (objective 6: keep students informed).
            $students = array_column($db->fetchAll("SELECT student_id FROM enrollments WHERE offering_id = ? AND status = 'ACTIVE'", [$slot['offering_id']]), 'student_id');
            $what = $type === 'ONLINE'
                ? 'is ONLINE' . (!empty($data['meet_link']) ? ': ' . $data['meet_link'] : '')
                : 'moved to ' . ($db->fetchValue('SELECT code FROM rooms WHERE id = ?', [$roomId]) ?? '?') . " {$start}–{$end}";
            NotificationService::notifyMany($students, 'CLASS_' . $type, "{$slot['subject_code']} on $date $what", $data['reason'] ?? null, '/me/schedule?week_of=' . $date);

            // ONLINE frees the usual room; a move frees the old one if the room changed.
            if ($slot['room_id'] !== null && ($type === 'ONLINE' || (int) $roomId !== (int) $slot['room_id'])) {
                QueueService::promote((int) $slot['room_id'], $date);
            }
            return $db->fetch('SELECT * FROM slot_changes WHERE id = ?', [$id]);
        });
    }

    public static function undoChange(User $user, int $changeId): void
    {
        $c = self::db()->fetch('SELECT * FROM slot_changes WHERE id = ?', [$changeId]) ?? throw HttpException::notFound('Change');
        $slot = self::slotForTeacher($user, (int) $c['meeting_slot_id'], $c['change_date']);
        self::db()->transaction(function (Database $db) use ($c, $slot) {
            if ($slot['room_id'] !== null) {
                $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$slot['room_id']]);
                $taken = OccupancyService::reservationsIn((int) $slot['room_id'], $c['change_date'], substr($slot['start_time'], 0, 5), substr($slot['end_time'], 0, 5));
                if ($taken !== []) {
                    throw HttpException::conflict('The usual room was booked meanwhile, so this change cannot be undone.', 'ROOM_TAKEN');
                }
            }
            $db->execute('DELETE FROM slot_changes WHERE id = ?', [$c['id']]);
            AuditLogger::log(AuditLogger::SLOT_CHANGE_UNDO, 'slot_change', (int) $c['id']);
        });
    }

    /**
     * Releases list. Program Head and admin see who released (decision Dec 5);
     * a teacher sees only their own. ?date_from&date_to
     */
    public static function releases(User $user, array $q): array
    {
        $seeAll = $user->can('reports.view') || $user->isAdmin();
        $where = ['1 = 1'];
        $params = [];
        if (!$seeAll) {
            $where[] = 'sr.released_by = ?';
            $params[] = $user->id;
        }
        if (!empty($q['date_from'])) {
            $where[] = 'sr.release_date >= ?';
            $params[] = $q['date_from'];
        }
        if (!empty($q['date_to'])) {
            $where[] = 'sr.release_date <= ?';
            $params[] = $q['date_to'];
        }
        $rows = self::db()->fetchAll(
            'SELECT sr.*, sub.code AS subject_code, s.code AS section_code, ms.start_time, ms.end_time, r.code AS room_code,
                    u.first_name, u.middle_name, u.last_name, u.suffix
               FROM slot_releases sr
               JOIN meeting_slots ms ON ms.id = sr.meeting_slot_id
               JOIN offerings o ON o.id = ms.offering_id
               JOIN sections s ON s.id = o.section_id
               JOIN subjects sub ON sub.id = o.subject_id
               LEFT JOIN rooms r ON r.id = ms.room_id
               LEFT JOIN users u ON u.id = sr.released_by
              WHERE ' . implode(' AND ', $where) . ' ORDER BY sr.release_date DESC LIMIT 500',
            $params
        );
        return array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'meeting_slot_id' => (int) $r['meeting_slot_id'], 'date' => $r['release_date'],
            'subject_code' => $r['subject_code'], 'section_code' => $r['section_code'], 'room_code' => $r['room_code'],
            'start_time' => substr($r['start_time'], 0, 5), 'end_time' => substr($r['end_time'], 0, 5),
            'reason' => $r['reason'],
            'released_by' => $r['last_name'] === null ? null : ['id' => (int) $r['released_by'], 'name' => NameFormatter::firstLast($r)],
        ], $rows);
    }

    public static function changes(User $user, array $q): array
    {
        $where = ['1 = 1'];
        $params = [];
        foreach (['meeting_slot_id' => 'sc.meeting_slot_id', 'date' => 'sc.change_date', 'change_type' => 'sc.change_type'] as $param => $col) {
            if (!empty($q[$param])) {
                $where[] = "$col = ?";
                $params[] = $q[$param];
            }
        }
        if (!empty($q['mine'])) {
            $where[] = 'o.teacher_id = ?';
            $params[] = $user->id;
        }
        return self::db()->fetchAll(
            'SELECT sc.*, sub.code AS subject_code, s.code AS section_code, r.code AS new_room_code
               FROM slot_changes sc
               JOIN meeting_slots ms ON ms.id = sc.meeting_slot_id
               JOIN offerings o ON o.id = ms.offering_id
               JOIN sections s ON s.id = o.section_id
               JOIN subjects sub ON sub.id = o.subject_id
               LEFT JOIN rooms r ON r.id = sc.new_room_id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY sc.change_date DESC LIMIT 500',
            $params
        );
    }

    /**
     * The slot, if $user teaches it (or is admin) and it really meets on $date
     * (right weekday, inside its term, not in the past).
     */
    private static function slotForTeacher(User $user, int $slotId, string $date): array
    {
        $slot = MeetingSlot::findOrFail($slotId, 'Meeting slot');
        $slot = $slot + self::db()->fetch('SELECT sub.code AS subject_code FROM offerings o JOIN subjects sub ON sub.id = o.subject_id WHERE o.id = ?', [$slot['offering_id']]);
        $isTeacher = $user->can('slots.manage_own') && (int) $slot['teacher_id'] === $user->id;
        if (!$isTeacher && !$user->isAdmin()) {
            throw HttpException::forbidden('Only the teacher of this class can change it for a day.');
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date) ?: throw new ValidationException(['date' => ['Must be a date in YYYY-MM-DD format.']]);
        if ((int) $d->format('N') !== (int) $slot['day_of_week']) {
            throw new ValidationException(['date' => ['This class does not meet on that weekday.']]);
        }
        if ($date < date('Y-m-d')) {
            throw new ValidationException(['date' => ['That date has passed.']]);
        }
        $term = self::db()->fetch('SELECT start_date, end_date FROM terms WHERE id = ?', [$slot['term_id']]);
        if ($term !== null && ($date < $term['start_date'] || $date > $term['end_date'])) {
            throw new ValidationException(['date' => ['That date is outside the term.']]);
        }
        return $slot;
    }
}
