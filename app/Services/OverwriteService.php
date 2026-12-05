<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;
use App\Patterns\Command\OverwriteCommand;

/**
 * Overwrites (CLAUDE.md §4.9 + leader's decisions of Dec 5, 2026).
 *
 *  - A teacher can take a slot that someone else holds: a booking
 *    (overwriteReservation) or one date of a class (overwriteClass).
 *    No approval needed — teachers are trusted.
 *  - The "room used" on an attendance session can also cause one
 *    automatically (fromAttendance).
 *  - Words: Reserved · (name) = original holder; Scheduled · (name) = who took it.
 *  - Undo: only Scheduled or Reserved. The Program Head is not involved.
 *  - An overwrite cannot be overwritten directly: make a new request on that
 *    slot (POST /reservations with on_overwrite_id); the Scheduled person
 *    accepts it, and the chain grows (original -> A -> B ...).
 */
final class OverwriteService
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    /** Take a booking. $data: reason, type?, purpose?, offering_id? */
    public static function overwriteReservation(User $user, int $reservationId, array $data): array
    {
        self::assertTeacher($user);
        return self::db()->transaction(function (Database $db) use ($user, $reservationId, $data) {
            $res = $db->fetch('SELECT * FROM reservations WHERE id = ?', [$reservationId])
                ?? throw HttpException::notFound('Reservation');
            $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$res['room_id']]); // first come, first served
            $res = $db->fetch('SELECT * FROM reservations WHERE id = ?', [$reservationId]);   // re-read under the lock

            if (!in_array($res['status'], ['PENDING', 'APPROVED'], true)) {
                throw HttpException::conflict('Only an active booking can be overwritten.', 'NOT_ACTIVE');
            }
            if ((int) $res['requested_by'] === $user->id) {
                throw HttpException::conflict('This booking is already yours.', 'OWN_SLOT');
            }
            self::assertNotOver($res['reservation_date'], $res['end_time']);
            $active = self::activeOverwriteHolding($reservationId);
            if ($res['source'] === 'OVERWRITE' && $active !== null) {
                throw HttpException::conflict(
                    'An overwrite cannot be overwritten directly. Make a new request on this slot instead (POST /reservations with on_overwrite_id).',
                    'OVERWRITE_OF_OVERWRITE',
                    ['on_overwrite_id' => (int) $active['id']]
                );
            }
            LockService::assertNotHeldByOther(LockService::roomKey((int) $res['room_id'], $res['reservation_date']), $user);

            $row = (new OverwriteCommand([
                'target_type'     => 'RESERVATION',
                'source'          => 'MANUAL',
                'reservation_id'  => (int) $res['id'],
                'date'            => $res['reservation_date'],
                'room_id'         => (int) $res['room_id'],
                'start_time'      => $res['start_time'],
                'end_time'        => $res['end_time'],
                'reserved_by'     => self::reservedHolderOf($res),
                'scheduled_by'    => $user->id,
                'reason'          => $data['reason'],
                'new_reservation' => [
                    'type'        => $data['type'] ?? $res['type'],
                    'purpose'     => $data['purpose'] ?? ('Overwrite: ' . $data['reason']),
                    'offering_id' => $data['offering_id'] ?? null,
                ],
            ]))->execute();
            LockService::release(LockService::roomKey((int) $res['room_id'], $res['reservation_date']), $user);
            return self::present($row);
        });
    }

    /** Take one date of someone else's class. $data: date, reason, type?, purpose?, offering_id? */
    public static function overwriteClass(User $user, int $meetingSlotId, array $data): array
    {
        self::assertTeacher($user);
        return self::db()->transaction(function (Database $db) use ($user, $meetingSlotId, $data) {
            $occurrence = self::occurrence($meetingSlotId, $data['date']);
            if ($occurrence['room'] === null) {
                throw HttpException::conflict('This class has no room that day.', 'NO_ROOM');
            }
            $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$occurrence['room']['id']]);
            $occurrence = self::occurrence($meetingSlotId, $data['date']); // re-read under the lock

            if ($occurrence['status'] === 'OVERWRITTEN') {
                throw HttpException::conflict(
                    'This class was already overwritten that day. Make a new request on that slot instead.',
                    'OVERWRITE_OF_OVERWRITE',
                    ['on_overwrite_id' => $occurrence['overwrite']['id']]
                );
            }
            if (!in_array($occurrence['status'], OccupancyService::USES_ROOM, true)) {
                throw HttpException::conflict('This class is not using its room that day (' . strtolower($occurrence['status']) . '). Book the room normally.', 'ROOM_FREE');
            }
            if ($occurrence['teacher_id'] === $user->id) {
                throw HttpException::conflict('This is your own class.', 'OWN_SLOT');
            }
            self::assertNotOver($data['date'], $occurrence['end_time']);
            LockService::assertNotHeldByOther(LockService::roomKey($occurrence['room']['id'], $data['date']), $user);

            $row = (new OverwriteCommand([
                'target_type'     => 'CLASS',
                'source'          => 'MANUAL',
                'meeting_slot_id' => $meetingSlotId,
                'date'            => $data['date'],
                'room_id'         => $occurrence['room']['id'],
                'start_time'      => $occurrence['start_time'],
                'end_time'        => $occurrence['end_time'],
                'reserved_by'     => $occurrence['teacher_id'],
                'scheduled_by'    => $user->id,
                'reason'          => $data['reason'],
                'new_reservation' => [
                    'type'        => $data['type'] ?? 'SPECIAL',
                    'purpose'     => $data['purpose'] ?? ('Overwrite: ' . $data['reason']),
                    'offering_id' => $data['offering_id'] ?? null,
                ],
            ]))->execute();
            LockService::release(LockService::roomKey($occurrence['room']['id'], $data['date']), $user);
            return self::present($row);
        });
    }

    /**
     * Called when an attendance session's room used belongs to someone else at
     * that time: one automatic overwrite per foreign holder (source ATTENDANCE).
     * Runs inside the attendance transaction. Returns the created rows.
     */
    public static function fromAttendance(array $session, int $teacherId, int $roomId, string $start, string $end): array
    {
        $created = [];
        $conflicts = OccupancyService::roomConflicts($roomId, $session['session_date'], $start, $end);
        foreach ($conflicts as $c) {
            $holderId = $c['holder']['id'] ?? null;
            if ($holderId === $teacherId) {
                continue; // the teacher's own class or booking
            }
            if ($c['kind'] === 'CLASS' && (int) $c['id'] === (int) ($session['meeting_slot_id'] ?? 0)) {
                continue; // the session's own meeting slot
            }
            if ($c['kind'] === 'ATTENDANCE') {
                continue; // another attendance session: both classes really were there; nothing to take
            }
            $spec = [
                'source'                => 'ATTENDANCE',
                'date'                  => $session['session_date'],
                'room_id'               => $roomId,
                'start_time'            => $c['start_time'],
                'end_time'              => $c['end_time'],
                'reserved_by'           => $holderId,
                'scheduled_by'          => $teacherId,
                'attendance_session_id' => (int) $session['id'],
                'reason'                => "Room used for {$session['subject_code']} {$session['section_code']} (attendance)",
            ];
            if ($c['kind'] === 'CLASS') {
                $spec += ['target_type' => 'CLASS', 'meeting_slot_id' => (int) $c['id']];
            } else {
                $spec += ['target_type' => 'RESERVATION', 'reservation_id' => (int) $c['id']];
                // The booking itself came from an overwrite: continue that chain, so the
                // older overwrite cannot be undone underneath this one (CHAIN_NOT_LAST)
                // and Reserved stays the original holder.
                $active = self::activeOverwriteHolding((int) $c['id']);
                if ($active !== null) {
                    $spec['previous_overwrite_id'] = (int) $active['id'];
                    $spec['reserved_by'] = $active['reserved_by'] === null ? null : (int) $active['reserved_by'];
                }
            }
            $created[] = self::present((new OverwriteCommand($spec))->execute());
        }
        return $created;
    }

    /** Undo the automatic overwrites of a session (its room used changed). */
    public static function undoForSession(int $sessionId, User $by): void
    {
        $rows = self::db()->fetchAll(
            "SELECT id, scheduled_by FROM overwrites WHERE attendance_session_id = ? AND status = 'ACTIVE' ORDER BY id DESC",
            [$sessionId]
        );
        foreach ($rows as $r) {
            OverwriteCommand::load((int) $r['id'])->undo($by, 'Room used was changed on the attendance session');
        }
    }

    /** Undo (Command): only Scheduled or Reserved. */
    public static function undo(User $user, int $overwriteId, ?string $note): array
    {
        return self::db()->transaction(function (Database $db) use ($user, $overwriteId, $note) {
            $roomId = $db->fetchValue('SELECT room_id FROM overwrites WHERE id = ?', [$overwriteId])
                ?? throw HttpException::notFound('Overwrite');
            $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$roomId]);
            $row = OverwriteCommand::load($overwriteId)->undo($user, $note);
            // INTEGRATION: queue promotion is not needed here — the slot goes back to Reserved.
            return self::present($row);
        });
    }

    /** One overwrite with names and the whole chain (original -> … -> latest). */
    public static function show(User $user, int $overwriteId): array
    {
        $row = self::db()->fetch('SELECT * FROM overwrites WHERE id = ?', [$overwriteId])
            ?? throw HttpException::notFound('Overwrite');
        self::assertCanView($user, $row);
        $out = self::present($row);
        $out['chain'] = self::chain($overwriteId);
        return $out;
    }

    /** Overwrites the user is part of (admin: all). ?status=ACTIVE|UNDONE&date=&room_id= */
    public static function listFor(User $user, array $query): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!$user->isAdmin()) {
            $where[] = '(o.reserved_by = ? OR o.scheduled_by = ?)';
            array_push($params, $user->id, $user->id);
        }
        foreach (['status' => 'o.status', 'date' => 'o.overwrite_date', 'room_id' => 'o.room_id', 'source' => 'o.source'] as $param => $col) {
            if (!empty($query[$param])) {
                $where[] = "$col = ?";
                $params[] = $query[$param];
            }
        }
        $rows = self::db()->fetchAll(
            'SELECT o.* FROM overwrites o WHERE ' . implode(' AND ', $where) . ' ORDER BY o.created_at DESC, o.id DESC LIMIT 200',
            $params
        );
        return array_map([self::class, 'present'], $rows);
    }

    /** The full chain, oldest first. */
    public static function chain(int $overwriteId): array
    {
        $db = self::db();
        // Walk back to the first overwrite of this slot…
        $first = $overwriteId;
        while (($prev = $db->fetchValue('SELECT previous_overwrite_id FROM overwrites WHERE id = ?', [$first])) !== null) {
            $first = (int) $prev;
        }
        // …then forward through the links.
        $chain = [];
        $current = $db->fetch('SELECT * FROM overwrites WHERE id = ?', [$first]);
        while ($current !== null) {
            $chain[] = self::present($current);
            $current = $db->fetch('SELECT * FROM overwrites WHERE previous_overwrite_id = ? ORDER BY id LIMIT 1', [$current['id']]);
        }
        $original = $chain[0]['reserved'] ?? null;
        return ['original' => $original === null ? null : ['label' => 'Reserved', 'user' => $original], 'steps' => $chain];
    }

    /** The ACTIVE overwrite whose booking is $reservationId (i.e. the slot is held through an overwrite). */
    public static function activeOverwriteHolding(int $reservationId): ?array
    {
        return self::db()->fetch(
            "SELECT * FROM overwrites WHERE new_reservation_id = ? AND status = 'ACTIVE' ORDER BY id DESC LIMIT 1",
            [$reservationId]
        );
    }

    /**
     * Executes the chained overwrite when the Scheduled person accepts a new
     * request on their overwritten slot (called by ReservationService::approve).
     */
    public static function acceptRequest(array $request, array $previousOverwrite): array
    {
        $holderReservation = self::db()->fetch('SELECT * FROM reservations WHERE id = ?', [$previousOverwrite['new_reservation_id']]);
        $row = (new OverwriteCommand([
            'target_type'           => 'RESERVATION',
            'source'                => 'MANUAL',
            'reservation_id'        => (int) $holderReservation['id'],
            'date'                  => $holderReservation['reservation_date'],
            'room_id'               => (int) $holderReservation['room_id'],
            'start_time'            => $holderReservation['start_time'],
            'end_time'              => $holderReservation['end_time'],
            'reserved_by'           => $previousOverwrite['reserved_by'] === null ? null : (int) $previousOverwrite['reserved_by'],
            'scheduled_by'          => (int) $request['requested_by'],
            'previous_overwrite_id' => (int) $previousOverwrite['id'],
            'use_reservation_id'    => (int) $request['id'],
            'reason'                => 'New request on an overwritten slot: ' . $request['purpose'],
        ]))->execute();
        return self::present($row);
    }

    /** API shape of one overwrite row, with Reserved / Scheduled names. */
    public static function present(array $o): array
    {
        $names = self::db()->fetchAll(
            'SELECT id, first_name, middle_name, last_name, suffix FROM users WHERE id IN (?, ?, ?)',
            [(int) ($o['reserved_by'] ?? 0), (int) $o['scheduled_by'], (int) ($o['undone_by'] ?? 0)]
        );
        $byId = [];
        foreach ($names as $n) {
            $byId[(int) $n['id']] = ['id' => (int) $n['id'], 'name' => NameFormatter::firstLast($n)];
        }
        $room = self::db()->fetch('SELECT id, room_no, code, name FROM rooms WHERE id = ?', [$o['room_id']]);
        return [
            'id'                    => (int) $o['id'],
            'target_type'           => $o['target_type'],
            'source'                => $o['source'],
            'reservation_id'        => $o['reservation_id'] === null ? null : (int) $o['reservation_id'],
            'meeting_slot_id'       => $o['meeting_slot_id'] === null ? null : (int) $o['meeting_slot_id'],
            'date'                  => $o['overwrite_date'],
            'start_time'            => substr($o['start_time'], 0, 5),
            'end_time'              => substr($o['end_time'], 0, 5),
            'room'                  => $room,
            'reserved'              => $o['reserved_by'] === null ? null : ($byId[(int) $o['reserved_by']] ?? null),
            'scheduled'             => $byId[(int) $o['scheduled_by']] ?? null,
            'label'                 => 'Overwritten · Scheduled · ' . ($byId[(int) $o['scheduled_by']]['name'] ?? '?'),
            'new_reservation_id'    => $o['new_reservation_id'] === null ? null : (int) $o['new_reservation_id'],
            'attendance_session_id' => $o['attendance_session_id'] === null ? null : (int) $o['attendance_session_id'],
            'previous_overwrite_id' => $o['previous_overwrite_id'] === null ? null : (int) $o['previous_overwrite_id'],
            'reason'                => $o['reason'],
            'status'                => $o['status'],
            'undone_by'             => $o['undone_by'] === null ? null : ($byId[(int) $o['undone_by']] ?? null),
            'undone_at'             => $o['undone_at'],
            'undo_note'             => $o['undo_note'],
            'created_at'            => $o['created_at'],
        ];
    }

    // ------------------------------------------------------------------

    /** A slot that has already ended cannot be taken any more. */
    private static function assertNotOver(string $date, string $end): void
    {
        if (strtotime($date . ' ' . substr($end, 0, 5)) <= time()) {
            throw HttpException::conflict('That slot has already ended.', 'TOO_LATE');
        }
    }

    private static function assertTeacher(User $user): void
    {
        if (!$user->can('reservations.overwrite')) {
            throw HttpException::forbidden('Only teachers can overwrite a room.');
        }
    }

    private static function assertCanView(User $user, array $o): void
    {
        if (!$user->isAdmin() && !in_array($user->id, [(int) $o['scheduled_by'], (int) ($o['reserved_by'] ?? 0)], true)) {
            throw HttpException::forbidden('Only the people involved (Reserved and Scheduled) can see this overwrite.');
        }
    }

    /** The class occurrence of one slot on one date (404 if it doesn't meet that day). */
    private static function occurrence(int $meetingSlotId, string $date): array
    {
        $slot = self::db()->fetch('SELECT offering_id FROM meeting_slots WHERE id = ?', [$meetingSlotId])
            ?? throw HttpException::notFound('Meeting slot');
        foreach (OccupancyService::classesOn($date, ['offering_ids' => [(int) $slot['offering_id']]]) as $c) {
            if ($c['meeting_slot_id'] === $meetingSlotId) {
                return $c;
            }
        }
        throw new HttpException(422, 'This class does not meet on that date.', ['date' => ['The class does not meet on that date.']]);
    }

    /** The original holder (Reserved) of a booking, following an overwrite chain back. */
    private static function reservedHolderOf(array $reservation): int
    {
        $active = self::activeOverwriteHolding((int) $reservation['id']);
        return $active !== null && $active['reserved_by'] !== null ? (int) $active['reserved_by'] : (int) $reservation['requested_by'];
    }
}
