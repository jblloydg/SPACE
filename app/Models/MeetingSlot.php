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
}
