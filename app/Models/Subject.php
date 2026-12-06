<?php

declare(strict_types=1);

namespace App\Models;

final class Subject extends Model
{
    protected static string $table = 'subjects';
    protected static array $columns = ['code', 'title', 'description', 'subject_type', 'units', 'lecture_hours', 'lab_hours', 'year_level', 'semester', 'pre_elective_id', 'is_active', 'deleted_at', 'subject_no'];
    protected static array $filters = [
        'year_level'      => 't.year_level',
        'semester'        => 't.semester',
        'pre_elective_id' => 't.pre_elective_id',
        'is_active'       => 't.is_active',
        'subject_type'    => 't.subject_type',
    ];
    protected static array $searchable = ['t.code', 't.title', 't.subject_no', 't.description'];
    protected static string $orderBy = 't.code';

    /** Creates the subject and gives it its tracing number (SUBJ-0001). */
    public static function create(array $data): int
    {
        $id = parent::create($data);
        self::db()->execute("UPDATE subjects SET subject_no = CONCAT('SUBJ-', LPAD(id, 4, '0')) WHERE id = ?", [$id]);
        return $id;
    }

    /** Hide instead of delete (leader's decision, Dec 5 2026): offerings keep pointing at it. */
    public static function hide(int $id): void
    {
        self::db()->execute('UPDATE subjects SET deleted_at = NOW(), is_active = 0 WHERE id = ?', [$id]);
    }
}
