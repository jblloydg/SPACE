<?php

declare(strict_types=1);

namespace App\Models;

final class AttendanceSession extends Model
{
    protected static string $table = 'attendance_sessions';
    protected static array $columns = ['offering_id', 'meeting_slot_id', 'room_id', 'room_other', 'session_date', 'start_time', 'end_time', 'topic', 'status', 'qr_mode', 'qr_opened_at', 'created_by'];
    protected static array $filters = [
        'offering_id'  => 't.offering_id',
        'session_date' => 't.session_date',
        'status'       => 't.status',
        'section_id'   => 'o.section_id',
        'room_id'      => 't.room_id',
    ];
    protected static string $orderBy = 't.session_date DESC, t.start_time DESC';

    protected static function baseSelect(): string
    {
        return "SELECT t.*, o.teacher_id, o.section_id, s.code AS section_code, s.adviser_id, s.mayor_id,
                       sub.code AS subject_code, sub.title AS subject_title,
                       rm.room_no, rm.code AS room_code, rm.name AS room_name,
                       IF(t.room_id IS NULL, 'Others', rm.code) AS room_used_label,
                       SUM(ar.status = 'PRESENT') AS present_count,
                       SUM(ar.status = 'ABSENT')  AS absent_count,
                       SUM(ar.status = 'LATE')    AS late_count,
                       SUM(ar.status = 'EXCUSED') AS excused_count
                  FROM attendance_sessions t
                  JOIN offerings o ON o.id = t.offering_id
                  JOIN sections s ON s.id = o.section_id
                  JOIN subjects sub ON sub.id = o.subject_id
                  LEFT JOIN rooms rm ON rm.id = t.room_id
                  LEFT JOIN attendance_records ar ON ar.session_id = t.id";
    }

    /** The SUM()s need GROUP BY, so find()/list() wrap the base select. */
    public static function find(int $id): ?array
    {
        return self::db()->fetch(static::baseSelect() . ' WHERE t.id = ? GROUP BY t.id', [$id]);
    }

    public static function list(array $query, string $extraWhere = '', array $extraParams = []): array
    {
        [$where, $params] = static::buildWhere($query);
        if ($extraWhere !== '') {
            $where[] = "($extraWhere)";
            $params = array_merge($params, $extraParams);
        }
        $sql = static::baseSelect() . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' GROUP BY t.id ORDER BY ' . static::$orderBy . ' LIMIT 200';
        $rows = self::db()->fetchAll($sql, $params);
        return [$rows, ['total' => count($rows)]];
    }
}
