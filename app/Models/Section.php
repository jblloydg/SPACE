<?php

declare(strict_types=1);

namespace App\Models;

final class Section extends Model
{
    protected static string $table = 'sections';
    protected static array $columns = ['term_id', 'year_level', 'pre_elective_id', 'letter', 'code', 'adviser_id', 'mayor_id'];
    protected static array $filters = [
        'term_id'         => 't.term_id',
        'year_level'      => 't.year_level',
        'pre_elective_id' => 't.pre_elective_id',
        'adviser_id'      => 't.adviser_id',
    ];
    protected static array $searchable = ['t.code'];
    protected static string $orderBy = 't.year_level, t.code';

    protected static function baseSelect(): string
    {
        return "SELECT t.*, tm.label AS term_label, pe.code AS pre_elective_code,
                       CONCAT_WS(', ', a.last_name, a.first_name) AS adviser_name,
                       CONCAT_WS(', ', m.last_name, m.first_name) AS mayor_name,
                       (SELECT COUNT(*) FROM offerings o WHERE o.section_id = t.id) AS offering_count
                  FROM sections t
                  JOIN terms tm ON tm.id = t.term_id
                  LEFT JOIN pre_electives pe ON pe.id = t.pre_elective_id
                  LEFT JOIN users a ON a.id = t.adviser_id
                  LEFT JOIN users m ON m.id = t.mayor_id";
    }
}
