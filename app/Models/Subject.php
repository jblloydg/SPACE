<?php

declare(strict_types=1);

namespace App\Models;

final class Subject extends Model
{
    protected static string $table = 'subjects';
    protected static array $columns = ['code', 'title', 'units', 'lecture_hours', 'lab_hours', 'year_level', 'semester', 'pre_elective_id', 'is_active'];
    protected static array $filters = [
        'year_level'      => 't.year_level',
        'semester'        => 't.semester',
        'pre_elective_id' => 't.pre_elective_id',
        'is_active'       => 't.is_active',
    ];
    protected static array $searchable = ['t.code', 't.title'];
    protected static string $orderBy = 't.code';
}
