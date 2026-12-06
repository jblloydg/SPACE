<?php

declare(strict_types=1);

namespace App\Models;

final class Offering extends Model
{
    protected static string $table = 'offerings';
    protected static array $columns = ['section_id', 'subject_id', 'teacher_id', 'claimed_at', 'assigned_by', 'capacity'];
    protected static array $filters = [
        'section_id' => 't.section_id',
        'subject_id' => 't.subject_id',
        'teacher_id' => 't.teacher_id',
        'term_id'    => 's.term_id',
    ];
    protected static array $searchable = ['sub.code', 'sub.title', 's.code'];
    protected static string $orderBy = 's.code, sub.code';

    protected static function baseSelect(): string
    {
        return "SELECT t.*, s.code AS section_code, s.term_id, s.year_level, s.adviser_id,
                       sub.code AS subject_code, sub.title AS subject_title, sub.units,
                       CONCAT_WS(', ', u.last_name, u.first_name) AS teacher_name,
                       (SELECT COUNT(*) FROM enrollments e WHERE e.offering_id = t.id AND e.status = 'ACTIVE') AS enrolled_count
                  FROM offerings t
                  JOIN sections s ON s.id = t.section_id
                  JOIN subjects sub ON sub.id = t.subject_id
                  LEFT JOIN users u ON u.id = t.teacher_id";
    }
}
