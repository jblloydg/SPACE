<?php

declare(strict_types=1);

namespace App\Models;

final class MeetingSlot extends Model
{
    protected static string $table = 'meeting_slots';
    protected static array $columns = ['offering_id', 'day_of_week', 'start_time', 'end_time', 'room_id', 'slot_type'];
    protected static array $filters = [
        'offering_id' => 't.offering_id',
        'room_id'     => 't.room_id',
        'day_of_week' => 't.day_of_week',
        'section_id'  => 'o.section_id',
    ];
    protected static string $orderBy = 't.day_of_week, t.start_time';

    protected static function baseSelect(): string
    {
        return 'SELECT t.*, r.code AS room_code, r.name AS room_name, o.section_id, o.teacher_id, s.term_id, s.adviser_id
                  FROM meeting_slots t
                  JOIN offerings o ON o.id = t.offering_id
                  JOIN sections s ON s.id = o.section_id
                  LEFT JOIN rooms r ON r.id = t.room_id';
    }

    /**
     * Another class already in this room at an overlapping time, same day, same term?
     * Two ranges overlap when startA < endB AND startB < endA.
     */
    public static function findRoomClash(int $roomId, int $day, string $start, string $end, int $termId, ?int $ignoreSlotId = null): ?array
    {
        return self::db()->fetch(
            "SELECT ms.id, s.code AS section_code, sub.code AS subject_code, ms.start_time, ms.end_time
               FROM meeting_slots ms
               JOIN offerings o ON o.id = ms.offering_id
               JOIN sections s ON s.id = o.section_id
               JOIN subjects sub ON sub.id = o.subject_id
              WHERE ms.room_id = ? AND ms.day_of_week = ? AND s.term_id = ?
                AND ms.start_time < ? AND ? < ms.end_time
                AND ms.id <> ?
              LIMIT 1",
            [$roomId, $day, $termId, $end, $start, $ignoreSlotId ?? 0]
        );
    }
}
