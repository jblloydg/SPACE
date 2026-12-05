<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;

/**
 * OccupancyService — "what really happens on this date?"
 *
 * A class's weekly meeting slot (day + time + room) repeats every week, but one
 * date can differ:
 *   - the teacher RELEASED it        -> no class, room free ("There's no class in this hour")
 *   - it was MOVED (slot_changes)    -> other room and/or time that day
 *   - it is ONLINE (slot_changes)    -> no room used, Meet link instead
 *   - a holiday / class suspension   -> no class (blocked_dates)
 *   - someone OVERWROTE its room     -> the class lost the room that day
 *   - released, then turned back ON while someone else held the room
 *                                    -> WAITING_ROOM: the teacher is in the queue
 *                                       (reservation_queue type CLASS); the room
 *                                       stays with the current holder meanwhile
 *
 * classesOn() applies all of that and returns the effective class occurrences of
 * one date. roomConflicts(), teacherConflicts() and sectionConflicts() use it for
 * the booking conflict checks (Strategy classes) and the Vacant Room Finder.
 */
final class OccupancyService
{
    /** Class statuses that still use their room. */
    public const USES_ROOM = ['SCHEDULED', 'MOVED'];

    /** Class statuses that still keep the teacher and section busy. */
    public const IS_HELD = ['SCHEDULED', 'MOVED', 'ONLINE'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /**
     * Effective class occurrences on $date (YYYY-MM-DD).
     *
     * $filter (all optional): teacher_id, section_id, offering_ids (array), room_id
     * (room_id is applied AFTER moves, so a class moved INTO the room is included).
     */
    public static function classesOn(string $date, array $filter = []): array
    {
        $day = (int) (new DateTimeImmutable($date))->format('N'); // 1 = Monday
        $where = ['ms.day_of_week = ?'];
        $params = [$date, $date, $date, $date, $day];

        if (!empty($filter['teacher_id'])) {
            $where[] = 'o.teacher_id = ?';
            $params[] = (int) $filter['teacher_id'];
        }
        if (!empty($filter['section_id'])) {
            $where[] = 'o.section_id = ?';
            $params[] = (int) $filter['section_id'];
        }
        if (isset($filter['offering_ids'])) {
            $ids = array_map('intval', $filter['offering_ids']);
            if ($ids === []) {
                return [];
            }
            $where[] = 'ms.offering_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        // Only terms that are running on that date have classes.
        $rows = self::db()->fetchAll(
            'SELECT ms.id AS meeting_slot_id, ms.offering_id, ms.day_of_week, ms.start_time, ms.end_time,
                    ms.room_id, ms.slot_type, o.section_id, o.teacher_id, s.code AS section_code, s.term_id,
                    sub.code AS subject_code, sub.title AS subject_title,
                    r.code AS room_code, r.name AS room_name,
                    rel.id AS release_id, rel.released_by, rel.reason AS release_reason,
                    ch.id AS change_id, ch.change_type, ch.new_room_id, ch.new_start_time, ch.new_end_time,
                    ch.meet_link, ch.reason AS change_reason, ch.new_room_other, ch.attendance_session_id AS change_session_id,
                    nr.code AS new_room_code, nr.name AS new_room_name,
                    (SELECT q.id FROM reservation_queue q
                      WHERE q.meeting_slot_id = ms.id AND q.queue_date = ? AND q.status = \'WAITING\' LIMIT 1) AS waiting_queue_id,
                    u.first_name, u.middle_name, u.last_name, u.suffix
               FROM meeting_slots ms
               JOIN offerings o  ON o.id = ms.offering_id
               JOIN sections s   ON s.id = o.section_id
               JOIN terms t      ON t.id = s.term_id AND ? BETWEEN t.start_date AND t.end_date
               JOIN subjects sub ON sub.id = o.subject_id
               LEFT JOIN rooms r ON r.id = ms.room_id
               LEFT JOIN slot_releases rel ON rel.meeting_slot_id = ms.id AND rel.release_date = ?
               LEFT JOIN slot_changes ch   ON ch.meeting_slot_id = ms.id AND ch.change_date = ?
               LEFT JOIN rooms nr ON nr.id = ch.new_room_id
               LEFT JOIN users u  ON u.id = o.teacher_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY ms.start_time',
            $params
        );
        if ($rows === []) {
            return [];
        }

        $blocks = self::blocksOn($date);
        $overwrites = self::classOverwritesOn($date, array_column($rows, 'meeting_slot_id'));

        $out = [];
        foreach ($rows as $r) {
            $entry = [
                'meeting_slot_id' => (int) $r['meeting_slot_id'],
                'offering_id'     => (int) $r['offering_id'],
                'section_id'      => (int) $r['section_id'],
                'teacher_id'      => $r['teacher_id'] === null ? null : (int) $r['teacher_id'],
                'teacher_name'    => $r['last_name'] === null ? null : NameFormatter::firstLast($r),
                'subject_code'    => $r['subject_code'],
                'subject_title'   => $r['subject_title'],
                'section_code'    => $r['section_code'],
                'slot_type'       => $r['slot_type'],
                'date'            => $date,
                'start_time'      => substr($r['start_time'], 0, 5),
                'end_time'        => substr($r['end_time'], 0, 5),
                'room'            => $r['room_id'] === null ? null : ['id' => (int) $r['room_id'], 'code' => $r['room_code'], 'name' => $r['room_name']],
                'status'          => 'SCHEDULED',
                'note'            => null,
                'meet_link'       => null,
                'original'        => null,
                'released_by'     => $r['released_by'] === null ? null : (int) $r['released_by'],
                'release_reason'  => $r['release_reason'],
                'overwrite'       => null,
                'room_other'      => null,   // MOVED to a place outside the room list
                'from_attendance' => false,  // MOVED because attendance was taken elsewhere
                'queue_id'        => null,   // WAITING_ROOM: the class owner's queue entry
            ];

            if ($r['change_type'] === 'MOVED') {
                $entry['original'] = ['room' => $entry['room'], 'start_time' => $entry['start_time'], 'end_time' => $entry['end_time']];
                if ($r['new_room_id'] !== null) {
                    $entry['room'] = ['id' => (int) $r['new_room_id'], 'code' => $r['new_room_code'], 'name' => $r['new_room_name']];
                } elseif ($r['new_room_other'] !== null) {
                    $entry['room'] = null; // held outside the room list ("Others…")
                    $entry['room_other'] = $r['new_room_other'];
                }
                $entry['from_attendance'] = $r['change_session_id'] !== null;
                $entry['start_time'] = $r['new_start_time'] !== null ? substr($r['new_start_time'], 0, 5) : $entry['start_time'];
                $entry['end_time'] = $r['new_end_time'] !== null ? substr($r['new_end_time'], 0, 5) : $entry['end_time'];
                $entry['status'] = 'MOVED';
                $entry['note'] = $r['change_reason'];
            } elseif ($r['change_type'] === 'ONLINE') {
                $entry['original'] = ['room' => $entry['room'], 'start_time' => $entry['start_time'], 'end_time' => $entry['end_time']];
                $entry['room'] = null;
                $entry['status'] = 'ONLINE';
                $entry['meet_link'] = $r['meet_link'];
                $entry['note'] = 'Online class';
            }
            if ($r['release_id'] !== null) {
                $entry['status'] = 'RELEASED';
                $entry['note'] = "There's no class in this hour.";
                $entry['meet_link'] = null;
                if ($r['waiting_queue_id'] !== null) {
                    // Turned back on, but someone holds the room: the teacher waits in the queue.
                    $entry['status'] = 'WAITING_ROOM';
                    $entry['note'] = 'Waiting for the room (in the queue).';
                    $entry['queue_id'] = (int) $r['waiting_queue_id'];
                }
            }
            $block = self::blockFor($blocks, $entry['room']['id'] ?? null, $entry['end_time']);
            if ($block !== null) {
                $entry['status'] = $block['type'] === 'SUSPENSION' ? 'SUSPENDED' : 'HOLIDAY';
                $entry['note'] = $block['name'];
            }
            // An overwrite took the class's room at that time: it only applies while the
            // class is still in that room (a class MOVED elsewhere keeps its new room).
            if (isset($overwrites[$entry['meeting_slot_id']]) && in_array($entry['status'], self::USES_ROOM, true)
                && $overwrites[$entry['meeting_slot_id']]['room_id'] === ($entry['room']['id'] ?? null)) {
                $o = $overwrites[$entry['meeting_slot_id']];
                $entry['status'] = 'OVERWRITTEN';
                $entry['overwrite'] = $o;
                $entry['note'] = 'Overwritten · Scheduled · ' . $o['scheduled']['name'];
            }

            if (!empty($filter['room_id']) && (int) ($entry['room']['id'] ?? 0) !== (int) $filter['room_id']) {
                continue;
            }
            $out[] = $entry;
        }
        return $out;
    }

    /** Active bookings (PENDING/APPROVED) in a room that overlap the range. */
    public static function reservationsIn(int $roomId, string $date, ?string $start = null, ?string $end = null, array $ignoreIds = []): array
    {
        $sql = "SELECT r.*, u.first_name, u.middle_name, u.last_name, u.suffix
                  FROM reservations r JOIN users u ON u.id = r.requested_by
                 WHERE r.room_id = ? AND r.reservation_date = ? AND r.status IN ('PENDING','APPROVED')";
        $params = [$roomId, $date];
        if ($start !== null && $end !== null) {
            $sql .= ' AND r.start_time < ? AND ? < r.end_time';
            array_push($params, $end, $start);
        }
        if ($ignoreIds !== []) {
            $sql .= ' AND r.id NOT IN (' . implode(',', array_map('intval', $ignoreIds)) . ')';
        }
        return self::db()->fetchAll($sql . ' ORDER BY r.start_time', $params);
    }

    /**
     * Everything that keeps $roomId busy on $date between $start and $end.
     * Each item: kind (CLASS|RESERVATION), id, start_time, end_time, label, holder {id,name}.
     */
    public static function roomConflicts(int $roomId, string $date, string $start, string $end, array $ignoreReservationIds = []): array
    {
        $found = [];
        foreach (self::classesOn($date, ['room_id' => $roomId]) as $c) {
            if (in_array($c['status'], self::USES_ROOM, true) && TimeGrid::overlaps($c['start_time'], $c['end_time'], $start, $end)) {
                $found[] = [
                    'kind'            => 'CLASS',
                    'id'              => $c['meeting_slot_id'],
                    'start_time'      => $c['start_time'],
                    'end_time'        => $c['end_time'],
                    'label'           => "{$c['subject_code']} {$c['section_code']}",
                    'holder'          => $c['teacher_id'] === null ? null : ['id' => $c['teacher_id'], 'name' => $c['teacher_name']],
                    'holder_label'    => 'Reserved',
                    'overwritable'    => true,
                ];
            }
        }
        foreach (self::reservationsIn($roomId, $date, $start, $end, $ignoreReservationIds) as $r) {
            $found[] = [
                'kind'         => 'RESERVATION',
                'id'           => (int) $r['id'],
                'start_time'   => substr($r['start_time'], 0, 5),
                'end_time'     => substr($r['end_time'], 0, 5),
                'label'        => $r['purpose'],
                'status'       => $r['status'],
                'holder'       => ['id' => (int) $r['requested_by'], 'name' => NameFormatter::firstLast($r)],
                'holder_label' => $r['source'] === 'DIRECT' ? 'Reserved' : 'Scheduled',
                // A slot held through an overwrite needs a new request instead (§4.9).
                'overwritable' => $r['source'] !== 'OVERWRITE',
            ];
        }
        // An attendance session that is not one of the room's own classes (an
        // extra meeting with no meeting slot) also keeps the room busy.
        foreach (self::extraSessionsIn($roomId, $date, $start, $end) as $t) {
            $found[] = [
                'kind'         => 'ATTENDANCE',
                'id'           => (int) $t['id'],
                'start_time'   => substr($t['start_time'], 0, 5),
                'end_time'     => substr((string) $t['end_time'], 0, 5),
                'label'        => "{$t['subject_code']} {$t['section_code']} (attendance)",
                'holder'       => $t['teacher_id'] === null ? null : ['id' => (int) $t['teacher_id'], 'name' => NameFormatter::firstLast($t)],
                'holder_label' => 'Reserved',
                'overwritable' => false,
            ];
        }
        return $found;
    }

    /** Attendance sessions with no meeting slot held in $roomId on $date (optionally overlapping a range). */
    public static function extraSessionsIn(int $roomId, string $date, ?string $start = null, ?string $end = null): array
    {
        $sql = "SELECT t.id, t.start_time, t.end_time, o.teacher_id, s.code AS section_code, sub.code AS subject_code,
                       u.first_name, u.middle_name, u.last_name, u.suffix
                  FROM attendance_sessions t
                  JOIN offerings o ON o.id = t.offering_id
                  JOIN sections s ON s.id = o.section_id
                  JOIN subjects sub ON sub.id = o.subject_id
                  LEFT JOIN users u ON u.id = o.teacher_id
                 WHERE t.room_id = ? AND t.session_date = ? AND t.meeting_slot_id IS NULL";
        $params = [$roomId, $date];
        if ($start !== null && $end !== null) {
            $sql .= ' AND t.start_time < ? AND ? < t.end_time';
            array_push($params, $end, $start);
        }
        return self::db()->fetchAll($sql . ' ORDER BY t.start_time', $params);
    }

    /** The teacher is busy if they hold a class (incl. online) or a booking at that time. */
    public static function teacherConflicts(int $teacherId, string $date, string $start, string $end, array $ignoreReservationIds = [], ?int $ignoreOfferingId = null): array
    {
        $found = [];
        foreach (self::classesOn($date, ['teacher_id' => $teacherId]) as $c) {
            if ($c['offering_id'] === $ignoreOfferingId) {
                continue;
            }
            if (in_array($c['status'], self::IS_HELD, true) && TimeGrid::overlaps($c['start_time'], $c['end_time'], $start, $end)) {
                $found[] = ['kind' => 'CLASS', 'id' => $c['meeting_slot_id'], 'label' => "{$c['subject_code']} {$c['section_code']}", 'start_time' => $c['start_time'], 'end_time' => $c['end_time']];
            }
        }
        $sql = "SELECT id, purpose, start_time, end_time FROM reservations
                 WHERE requested_by = ? AND reservation_date = ? AND status IN ('PENDING','APPROVED')
                   AND start_time < ? AND ? < end_time";
        $params = [$teacherId, $date, $end, $start];
        if ($ignoreReservationIds !== []) {
            $sql .= ' AND id NOT IN (' . implode(',', array_map('intval', $ignoreReservationIds)) . ')';
        }
        foreach (self::db()->fetchAll($sql, $params) as $r) {
            $found[] = ['kind' => 'RESERVATION', 'id' => (int) $r['id'], 'label' => $r['purpose'], 'start_time' => substr($r['start_time'], 0, 5), 'end_time' => substr($r['end_time'], 0, 5)];
        }
        return $found;
    }

    /** The section is busy if it has a class (incl. online) or a booking at that time. */
    public static function sectionConflicts(int $sectionId, string $date, string $start, string $end, array $ignoreReservationIds = [], ?int $ignoreOfferingId = null): array
    {
        $found = [];
        foreach (self::classesOn($date, ['section_id' => $sectionId]) as $c) {
            if ($c['offering_id'] === $ignoreOfferingId) {
                continue;
            }
            if (in_array($c['status'], self::IS_HELD, true) && TimeGrid::overlaps($c['start_time'], $c['end_time'], $start, $end)) {
                $found[] = ['kind' => 'CLASS', 'id' => $c['meeting_slot_id'], 'label' => "{$c['subject_code']} {$c['section_code']}", 'start_time' => $c['start_time'], 'end_time' => $c['end_time']];
            }
        }
        $sql = "SELECT id, purpose, start_time, end_time FROM reservations
                 WHERE section_id = ? AND reservation_date = ? AND status IN ('PENDING','APPROVED')
                   AND start_time < ? AND ? < end_time";
        $params = [$sectionId, $date, $end, $start];
        if ($ignoreReservationIds !== []) {
            $sql .= ' AND id NOT IN (' . implode(',', array_map('intval', $ignoreReservationIds)) . ')';
        }
        foreach (self::db()->fetchAll($sql, $params) as $r) {
            $found[] = ['kind' => 'RESERVATION', 'id' => (int) $r['id'], 'label' => $r['purpose'], 'start_time' => substr($r['start_time'], 0, 5), 'end_time' => substr($r['end_time'], 0, 5)];
        }
        return $found;
    }

    /** Blocked-date rows (holiday, suspension, admin block) that apply on $date. */
    public static function blocksOn(string $date): array
    {
        return self::db()->fetchAll(
            'SELECT * FROM blocked_dates WHERE blocked_date = ? AND deleted_at IS NULL',
            [$date]
        );
    }

    /**
     * The block that hits a room/time, or null. A block with start_time only
     * affects what is still running after that time; room_id NULL = all rooms.
     */
    public static function blockFor(array $blocks, ?int $roomId, string $endTime): ?array
    {
        foreach ($blocks as $b) {
            $roomMatches = $b['room_id'] === null || ($roomId !== null && (int) $b['room_id'] === $roomId);
            $timeMatches = $b['start_time'] === null || TimeGrid::toMinutes($endTime) > TimeGrid::toMinutes($b['start_time']);
            if ($roomMatches && $timeMatches) {
                return $b;
            }
        }
        return null;
    }

    /** Active CLASS overwrites on $date, keyed by meeting_slot_id (latest in the chain wins). */
    public static function classOverwritesOn(string $date, array $slotIds): array
    {
        if ($slotIds === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $slotIds));
        $rows = self::db()->fetchAll(
            "SELECT o.*, ru.first_name AS r_first, ru.middle_name AS r_middle, ru.last_name AS r_last, ru.suffix AS r_suffix,
                    su.first_name AS s_first, su.middle_name AS s_middle, su.last_name AS s_last, su.suffix AS s_suffix
               FROM overwrites o
               LEFT JOIN users ru ON ru.id = o.reserved_by
               JOIN users su ON su.id = o.scheduled_by
              WHERE o.target_type = 'CLASS' AND o.status = 'ACTIVE' AND o.overwrite_date = ?
                AND o.meeting_slot_id IN ($in)
              ORDER BY o.id",
            [$date]
        );
        $out = [];
        foreach ($rows as $o) {
            $out[(int) $o['meeting_slot_id']] = self::overwriteSummary($o);
        }
        return $out;
    }

    /** Compact {id, source, reserved:{id,name}, scheduled:{id,name}, reason} of one overwrite row. */
    public static function overwriteSummary(array $o): array
    {
        $name = static fn (?string $f, ?string $m, ?string $l, ?string $s) => $l === null ? null
            : NameFormatter::firstLast(['first_name' => $f, 'middle_name' => $m, 'last_name' => $l, 'suffix' => $s]);
        return [
            'id'        => (int) $o['id'],
            'source'    => $o['source'],
            'room_id'   => (int) $o['room_id'],
            'reserved'  => $o['reserved_by'] === null ? null : ['id' => (int) $o['reserved_by'], 'name' => $name($o['r_first'], $o['r_middle'], $o['r_last'], $o['r_suffix'])],
            'scheduled' => ['id' => (int) $o['scheduled_by'], 'name' => $name($o['s_first'], $o['s_middle'], $o['s_last'], $o['s_suffix'])],
            'reason'    => $o['reason'],
        ];
    }
}
