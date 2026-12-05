<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Domain\User;
use DateTimeImmutable;

/**
 * Vacant Room Finder and room schedules (CLAUDE.md §4.6).
 */
final class RoomService
{
    /**
     * Rooms free for $duration minutes from $at (default now), with at least $capacity seats.
     * Each room also gets free_until: when it gets busy next that day (or the day's end).
     */
    public static function vacant(?string $at, int $duration, int $capacity = 0, ?string $roomType = null): array
    {
        $start = $at === null || $at === '' ? new DateTimeImmutable('now') : new DateTimeImmutable($at);
        $date = $start->format('Y-m-d');
        $from = $start->format('H:i');
        $to = TimeGrid::fromMinutes(min(TimeGrid::toMinutes($from) + max(15, $duration), 24 * 60 - 1));

        $sql = 'SELECT id, room_no, code, name, building, floor, capacity, room_type, notes
                  FROM rooms WHERE is_active = 1 AND deleted_at IS NULL AND COALESCE(capacity, 0) >= ?';
        $params = [$capacity];
        if ($roomType !== null && $roomType !== '') {
            $sql .= ' AND room_type = ?';
            $params[] = $roomType;
        }
        $rooms = Database::getInstance()->fetchAll($sql . ' ORDER BY code', $params);
        $blocks = OccupancyService::blocksOn($date);

        $free = [];
        foreach ($rooms as $room) {
            $roomId = (int) $room['id'];
            if (OccupancyService::blockFor($blocks, $roomId, $to) !== null) {
                continue;
            }
            if (OccupancyService::roomConflicts($roomId, $date, $from, $to) !== []) {
                continue;
            }
            // When does it get busy next today?
            $later = OccupancyService::roomConflicts($roomId, $date, $to, TimeGrid::dayEnd());
            usort($later, static fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
            $room['free_from'] = $from;
            $room['free_until'] = $later[0]['start_time'] ?? TimeGrid::dayEnd();
            $free[] = $room;
        }
        return [$free, ['date' => $date, 'from' => $from, 'to' => $to, 'duration' => $duration, 'capacity' => $capacity, 'total' => count($free)]];
    }

    /**
     * What happens in one room for $days days from $date (1 = day view, 7 = week view).
     * Released classes appear as "Available — There's no class in this hour" with
     * no subject or teacher, except for the Program Head / admin (decision Dec 5).
     * Each day also lists the free ranges on the 15-minute grid (for booking pickers).
     */
    public static function schedule(int $roomId, string $date, int $days, User $viewer): array
    {
        $seeAll = $viewer->can('reports.view') || $viewer->isAdmin();
        $out = [];
        $day = new DateTimeImmutable($date);
        for ($i = 0; $i < $days; $i++, $day = $day->modify('+1 day')) {
            $d = $day->format('Y-m-d');
            $items = [];
            foreach (OccupancyService::classesOn($d, ['room_id' => $roomId]) as $c) {
                $items[] = self::classItem($c, $seeAll);
            }
            // Released / online classes no longer "use" the room but students still look for them here.
            foreach (OccupancyService::classesOn($d) as $c) {
                if ($c['room'] === null && ($c['original']['room']['id'] ?? null) === $roomId) {
                    $items[] = self::classItem($c, $seeAll);
                } elseif ($c['status'] === 'RELEASED' && ($c['room']['id'] ?? null) === $roomId && !self::listed($items, $c)) {
                    $items[] = self::classItem($c, $seeAll);
                }
            }
            foreach (OccupancyService::reservationsIn($roomId, $d) as $r) {
                $items[] = [
                    'kind'         => 'RESERVATION',
                    'id'           => (int) $r['id'],
                    'type'         => $r['type'],
                    'start_time'   => substr($r['start_time'], 0, 5),
                    'end_time'     => substr($r['end_time'], 0, 5),
                    'status'       => $r['status'],
                    'label'        => $r['purpose'],
                    'holder_label' => ($r['source'] === 'DIRECT' ? 'Reserved' : 'Scheduled') . ' · ' . NameFormatter::firstLast($r),
                ];
            }
            foreach (OccupancyService::extraSessionsIn($roomId, $d) as $t) {
                $items[] = [
                    'kind'         => 'ATTENDANCE',
                    'id'           => (int) $t['id'],
                    'start_time'   => substr($t['start_time'], 0, 5),
                    'end_time'     => substr((string) $t['end_time'], 0, 5),
                    'status'       => 'HELD',
                    'label'        => "{$t['subject_code']} · {$t['section_code']} (attendance)",
                    'holder_label' => 'Reserved · ' . NameFormatter::firstLast($t),
                    'uses_room'    => true,
                ];
            }
            usort($items, static fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
            $blocks = array_values(array_filter(
                OccupancyService::blocksOn($d),
                static fn ($b) => $b['room_id'] === null || (int) $b['room_id'] === $roomId
            ));
            $out[] = [
                'date'      => $d,
                'day_name'  => $day->format('l'),
                'blocked'   => array_map(static fn ($b) => ['type' => $b['type'], 'name' => $b['name'], 'from' => $b['start_time'] === null ? null : substr($b['start_time'], 0, 5)], $blocks),
                'items'     => $items,
                // Who waits for this room that day, in order; a class owner is named
                // as the schedule owner (decision Dec 5, round 2).
                'queue'     => QueueService::forRoom($roomId, $d),
                'free'      => $blocks !== [] && $blocks[0]['start_time'] === null ? [] : self::freeRanges($items),
            ];
        }
        return $out;
    }

    /** Free ranges on the grid between the busy items (only items that use the room). */
    private static function freeRanges(array $items): array
    {
        $busy = array_filter($items, static fn ($i) => ($i['uses_room'] ?? ($i['kind'] === 'RESERVATION')));
        usort($busy, static fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
        $cursor = TimeGrid::dayStart();
        $free = [];
        foreach ($busy as $b) {
            if ($b['start_time'] > $cursor) {
                $free[] = ['from' => $cursor, 'to' => $b['start_time']];
            }
            if ($b['end_time'] > $cursor) {
                $cursor = $b['end_time'];
            }
        }
        if ($cursor < TimeGrid::dayEnd()) {
            $free[] = ['from' => $cursor, 'to' => TimeGrid::dayEnd()];
        }
        return $free;
    }

    private static function classItem(array $c, bool $seeAll): array
    {
        $usesRoom = in_array($c['status'], OccupancyService::USES_ROOM, true);
        if ($c['status'] === 'RELEASED' && !$seeAll) {
            // Anonymous to the public: just "available".
            return [
                'kind' => 'CLASS', 'id' => $c['meeting_slot_id'], 'start_time' => $c['start_time'], 'end_time' => $c['end_time'],
                'status' => 'RELEASED', 'label' => 'Available', 'note' => "There's no class in this hour.", 'uses_room' => false,
            ];
        }
        $item = [
            'kind'         => 'CLASS',
            'id'           => $c['meeting_slot_id'],
            'start_time'   => $c['start_time'],
            'end_time'     => $c['end_time'],
            'status'       => $c['status'],
            'label'        => "{$c['subject_code']} · {$c['section_code']}",
            'holder_label' => $c['teacher_name'] === null ? 'Unclaimed' : 'Reserved · ' . $c['teacher_name'],
            'note'         => $c['note'],
            'meet_link'    => $c['meet_link'],
            'overwrite'    => $c['overwrite'],
            'uses_room'    => $usesRoom,
        ];
        if ($c['status'] === 'WAITING_ROOM') {
            // Turned back on but the room is held: the owner waits in the queue, by name.
            $item['holder_label'] = 'Queue · ' . ($c['teacher_name'] ?? 'teacher') . ' (schedule owner)';
        }
        if ($seeAll && $c['status'] === 'RELEASED') {
            $item['released_by'] = $c['released_by'];
            $item['release_reason'] = $c['release_reason'];
        }
        return $item;
    }

    private static function listed(array $items, array $c): bool
    {
        foreach ($items as $i) {
            if ($i['kind'] === 'CLASS' && $i['id'] === $c['meeting_slot_id']) {
                return true;
            }
        }
        return false;
    }
}
