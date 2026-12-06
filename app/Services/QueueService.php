<?php

declare(strict_types=1);

namespace App\Services;

use App\Patterns\Observer\EventBus;
use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;
use App\Domain\UserFactory;
use App\Patterns\Strategy\ReservationType\ReservationTypes;

/**
 * Queue for a taken slot (CLAUDE.md §4.8 + decision Dec 5).
 *
 * join():    wait for a room/time that someone holds right now.
 * promote(): when the slot frees up (booking cancelled, class released or put
 *            online, overwrite undone…), the FIRST waiting person automatically
 *            gets the booking — shown as "Scheduled · (name)" — and is notified.
 *            Queue order = time of joining (milliseconds), first come first served.
 *
 * Class owners (decision Dec 5, round 2): a teacher who turns a released class
 * back ON while someone else holds the room joins the same queue (type CLASS,
 * meeting_slot_id set) — no special priority. Their entry shows the original
 * schedule's instructor by name. When promoted, the release is removed, so the
 * class is simply back on (no booking is made).
 */
final class QueueService
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    public static function join(User $user, array $data): array
    {
        if (!$user->can('reservations.queue') && !$user->can('reservations.create')) {
            throw HttpException::forbidden('Your role cannot queue for rooms.');
        }
        [$type, $req] = ReservationService::prepare($user, $data, true);

        $id = self::db()->transaction(function (Database $db) use ($user, $data, $type, $req) {
            $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$req['room_id']]);
            $roomTaken = OccupancyService::roomConflicts($req['room_id'], $req['date'], $req['start_time'], $req['end_time']);
            if ($roomTaken === []) {
                throw HttpException::conflict('This room is free at that time — book it directly instead of queueing.', 'ROOM_FREE');
            }
            if ($db->fetchValue(
                "SELECT 1 FROM reservation_queue WHERE user_id = ? AND room_id = ? AND queue_date = ? AND start_time = ? AND status = 'WAITING'",
                [$user->id, $req['room_id'], $req['date'], $req['start_time']]
            )) {
                throw HttpException::conflict('You are already in the queue for this slot.', 'ALREADY_QUEUED');
            }
            $id = $db->insert(
                'INSERT INTO reservation_queue (room_id, queue_date, start_time, end_time, user_id, type, purpose, offering_id, section_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$req['room_id'], $req['date'], $req['start_time'], $req['end_time'], $user->id, $type->code(), $data['purpose'], $req['offering_id'], $req['section_id']]
            );
            AuditLogger::log(AuditLogger::QUEUE_JOIN, 'reservation_queue', $id, ['room_id' => $req['room_id'], 'date' => $req['date'], 'start' => $req['start_time']]);
            return $id;
        });
        return self::show($user, $id);
    }

    public static function leave(User $user, int $id): array
    {
        $row = self::db()->fetch('SELECT * FROM reservation_queue WHERE id = ?', [$id]) ?? throw HttpException::notFound('Queue entry');
        if ((int) $row['user_id'] !== $user->id && !$user->isAdmin()) {
            throw HttpException::forbidden('This is not your queue entry.');
        }
        if ($row['status'] !== 'WAITING') {
            throw HttpException::conflict('Only a waiting entry can be cancelled.', 'NOT_WAITING');
        }
        self::db()->execute("UPDATE reservation_queue SET status = 'CANCELLED' WHERE id = ?", [$id]);
        AuditLogger::log(AuditLogger::QUEUE_CANCEL, 'reservation_queue', $id);
        return self::show($user, $id);
    }

    /**
     * Give freed slots in a room on a date to the first waiting people.
     * Call inside the transaction that freed the slot (the room row is locked).
     * Returns the reservations created.
     */
    public static function promote(int $roomId, string $date): array
    {
        $db = self::db();
        $db->execute(
            "UPDATE reservation_queue SET status = 'EXPIRED'
              WHERE status = 'WAITING' AND (queue_date < CURDATE() OR (queue_date = CURDATE() AND end_time <= CURTIME()))"
        );
        $waiting = $db->fetchAll(
            "SELECT * FROM reservation_queue WHERE room_id = ? AND queue_date = ? AND status = 'WAITING' ORDER BY created_at, id",
            [$roomId, $date]
        );
        $made = [];
        foreach ($waiting as $q) {
            if ($q['meeting_slot_id'] !== null) {
                if (self::promoteClass($q)) {
                    $made[] = ['class_back_on' => (int) $q['meeting_slot_id']];
                }
                continue;
            }
            $user = UserFactory::fromId((int) $q['user_id']);
            if ($user === null) {
                continue;
            }
            $type = ReservationTypes::for($q['type']);
            $req = [
                'room_id' => $roomId, 'date' => $date,
                'start_time' => substr($q['start_time'], 0, 5), 'end_time' => substr($q['end_time'], 0, 5),
                'offering_id' => $q['offering_id'] === null ? null : (int) $q['offering_id'],
                'section_id' => $q['section_id'] === null ? null : (int) $q['section_id'],
                'teacher_id' => $user->hasRole('FACULTY') ? $user->id : null,
            ];
            if (ReservationService::conflicts($type, $user, $req) !== []) {
                continue; // still taken for this person (or they became busy); keep waiting
            }
            $status = $type->needsApproval($user) ? 'PENDING' : 'APPROVED';
            $resId = $db->insert(
                "INSERT INTO reservations (room_id, type, reservation_date, start_time, end_time, requested_by, purpose,
                                           offering_id, section_id, source, status, decided_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'QUEUE', ?, ?)",
                [$roomId, $q['type'], $date, $req['start_time'], $req['end_time'], $user->id, $q['purpose'],
                 $req['offering_id'], $req['section_id'], $status, $status === 'APPROVED' ? date('Y-m-d H:i:s') : null]
            );
            $db->execute("UPDATE reservation_queue SET status = 'SCHEDULED', scheduled_reservation_id = ? WHERE id = ?", [$resId, $q['id']]);
            EventBus::publish('reservation.changed', ['ids' => [$resId]]);
            $room = $db->fetchValue('SELECT code FROM rooms WHERE id = ?', [$roomId]);
            NotificationService::notify($user->id, 'QUEUE_SCHEDULED', "You got $room from the queue",
                "Scheduled · you on $date {$req['start_time']}–{$req['end_time']}" . ($status === 'PENDING' ? ' (waiting for approval)' : '') . '.',
                "/reservations/$resId");
            AuditLogger::log(AuditLogger::QUEUE_PROMOTE, 'reservation_queue', (int) $q['id'], ['reservation_id' => $resId, 'status' => $status], $user->id);
            $made[] = $resId;
        }
        return $made;
    }

    /**
     * Class owner waits for their own class's room on $date (called when they turn
     * a released class back on and someone else holds the room). Returns the entry.
     */
    public static function joinForClass(User $teacher, array $slot, string $date): array
    {
        $db = self::db();
        $existing = $db->fetchValue(
            "SELECT id FROM reservation_queue WHERE meeting_slot_id = ? AND queue_date = ? AND status = 'WAITING'",
            [$slot['id'], $date]
        );
        if ($existing) {
            return self::show($teacher, (int) $existing);
        }
        $id = $db->insert(
            "INSERT INTO reservation_queue (room_id, queue_date, start_time, end_time, user_id, type, purpose, offering_id, section_id, meeting_slot_id)
             VALUES (?, ?, ?, ?, ?, 'CLASS', ?, ?, ?, ?)",
            [$slot['room_id'], $date, $slot['start_time'], $slot['end_time'], $teacher->id,
             'Class back on: ' . ($slot['subject_code'] ?? 'class'), $slot['offering_id'], $slot['section_id'] ?? null, $slot['id']]
        );
        AuditLogger::log(AuditLogger::QUEUE_JOIN, 'reservation_queue', $id, ['meeting_slot_id' => (int) $slot['id'], 'date' => $date, 'class_owner' => true]);
        return self::show($teacher, $id);
    }

    /** Cancel a class owner's waiting entry (the class was turned off again). */
    public static function cancelForClass(int $slotId, string $date): void
    {
        self::db()->execute(
            "UPDATE reservation_queue SET status = 'CANCELLED' WHERE meeting_slot_id = ? AND queue_date = ? AND status = 'WAITING'",
            [$slotId, $date]
        );
    }

    /**
     * Who is waiting for a room on a date, with names (shown on the room
     * schedule; the class owner is marked and named, decision Dec 5).
     */
    public static function forRoom(int $roomId, string $date): array
    {
        $rows = self::db()->fetchAll(
            self::selectSql() . " WHERE q.room_id = ? AND q.queue_date = ? AND q.status = 'WAITING' ORDER BY q.created_at, q.id",
            [$roomId, $date]
        );
        return array_map(static function ($q) {
            $out = self::present($q);
            $out['user'] = ['id' => (int) $q['user_id'], 'name' => NameFormatter::firstLast($q)];
            $out['label'] = $out['is_class_owner']
                ? 'Queue · ' . $out['user']['name'] . ' (schedule owner)'
                : 'Queue · ' . $out['user']['name'];
            return $out;
        }, $rows);
    }

    /** Turn a class back on for its date if its room is free now. */
    private static function promoteClass(array $q): bool
    {
        $db = self::db();
        $slotId = (int) $q['meeting_slot_id'];
        $date = $q['queue_date'];
        $start = substr($q['start_time'], 0, 5);
        $end = substr($q['end_time'], 0, 5);
        if (OccupancyService::roomConflicts((int) $q['room_id'], $date, $start, $end) !== []) {
            return false; // still held by someone else; keep waiting
        }
        $db->execute('DELETE FROM slot_releases WHERE meeting_slot_id = ? AND release_date = ?', [$slotId, $date]);
        $db->execute("UPDATE reservation_queue SET status = 'SCHEDULED' WHERE id = ?", [$q['id']]);
        $info = $db->fetch(
            'SELECT o.id AS offering_id, sub.code AS subject_code, r.code AS room_code
               FROM meeting_slots ms JOIN offerings o ON o.id = ms.offering_id
               JOIN subjects sub ON sub.id = o.subject_id LEFT JOIN rooms r ON r.id = ms.room_id WHERE ms.id = ?',
            [$slotId]
        );
        $when = "$date {$start}–{$end}";
        NotificationService::notify((int) $q['user_id'], 'QUEUE_CLASS_BACK', "Your class {$info['subject_code']} is back on",
            "The room {$info['room_code']} is free again: the class is on for $when.", '/me/timetable?week_of=' . $date);
        $students = array_column($db->fetchAll("SELECT student_id FROM enrollments WHERE offering_id = ? AND status = 'ACTIVE'", [$info['offering_id']]), 'student_id');
        NotificationService::notifyMany($students, 'CLASS_BACK_ON', "{$info['subject_code']} is on for $when", "Room {$info['room_code']}.", '/me/schedule?week_of=' . $date);
        AuditLogger::log(AuditLogger::QUEUE_PROMOTE, 'reservation_queue', (int) $q['id'], ['meeting_slot_id' => $slotId, 'class_back_on' => true], (int) $q['user_id']);
        return true;
    }

    /** My queue entries with my position in each line. */
    public static function mine(User $user, array $q): array
    {
        $params = [$user->id];
        $where = 'q.user_id = ?';
        if (!empty($q['status'])) {
            $where .= ' AND q.status = ?';
            $params[] = $q['status'];
        }
        $rows = self::db()->fetchAll(self::selectSql() . " WHERE $where ORDER BY q.queue_date DESC, q.start_time", $params);
        return array_map([self::class, 'present'], $rows);
    }

    public static function show(User $user, int $id): array
    {
        $row = self::db()->fetch(self::selectSql() . ' WHERE q.id = ?', [$id]) ?? throw HttpException::notFound('Queue entry');
        if ((int) $row['user_id'] !== $user->id && !$user->isAdmin()) {
            throw HttpException::forbidden('This is not your queue entry.');
        }
        return self::present($row);
    }

    private static function selectSql(): string
    {
        return "SELECT q.*, rm.code AS room_code, rm.name AS room_name,
                       qu.first_name, qu.middle_name, qu.last_name, qu.suffix,
                       (SELECT COUNT(*) FROM reservation_queue q2
                         WHERE q2.room_id = q.room_id AND q2.queue_date = q.queue_date AND q2.status = 'WAITING'
                           AND q2.start_time < q.end_time AND q.start_time < q2.end_time
                           AND (q2.created_at < q.created_at OR (q2.created_at = q.created_at AND q2.id < q.id))) + 1 AS position
                  FROM reservation_queue q JOIN rooms rm ON rm.id = q.room_id JOIN users qu ON qu.id = q.user_id";
    }

    private static function present(array $q): array
    {
        return [
            'id'                       => (int) $q['id'],
            'room'                     => ['id' => (int) $q['room_id'], 'code' => $q['room_code'], 'name' => $q['room_name']],
            'date'                     => $q['queue_date'],
            'start_time'               => substr($q['start_time'], 0, 5),
            'end_time'                 => substr($q['end_time'], 0, 5),
            'type'                     => $q['type'],
            'is_class_owner'           => $q['meeting_slot_id'] !== null,
            'meeting_slot_id'          => $q['meeting_slot_id'] === null ? null : (int) $q['meeting_slot_id'],
            'purpose'                  => $q['purpose'],
            'status'                   => $q['status'],
            'position'                 => $q['status'] === 'WAITING' ? (int) $q['position'] : null,
            'scheduled_reservation_id' => $q['scheduled_reservation_id'] === null ? null : (int) $q['scheduled_reservation_id'],
            'created_at'               => $q['created_at'],
        ];
    }
}
