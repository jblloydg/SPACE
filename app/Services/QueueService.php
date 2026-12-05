<?php

declare(strict_types=1);

namespace App\Services;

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
            $room = $db->fetchValue('SELECT code FROM rooms WHERE id = ?', [$roomId]);
            NotificationService::notify($user->id, 'QUEUE_SCHEDULED', "You got $room from the queue",
                "Scheduled · you on $date {$req['start_time']}–{$req['end_time']}" . ($status === 'PENDING' ? ' (waiting for approval)' : '') . '.',
                "/reservations/$resId");
            AuditLogger::log(AuditLogger::QUEUE_PROMOTE, 'reservation_queue', (int) $q['id'], ['reservation_id' => $resId, 'status' => $status], $user->id);
            $made[] = $resId;
        }
        return $made;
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
                       (SELECT COUNT(*) FROM reservation_queue q2
                         WHERE q2.room_id = q.room_id AND q2.queue_date = q.queue_date AND q2.status = 'WAITING'
                           AND q2.start_time < q.end_time AND q.start_time < q2.end_time
                           AND (q2.created_at < q.created_at OR (q2.created_at = q.created_at AND q2.id < q.id))) + 1 AS position
                  FROM reservation_queue q JOIN rooms rm ON rm.id = q.room_id";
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
            'purpose'                  => $q['purpose'],
            'status'                   => $q['status'],
            'position'                 => $q['status'] === 'WAITING' ? (int) $q['position'] : null,
            'scheduled_reservation_id' => $q['scheduled_reservation_id'] === null ? null : (int) $q['scheduled_reservation_id'],
            'created_at'               => $q['created_at'],
        ];
    }
}
