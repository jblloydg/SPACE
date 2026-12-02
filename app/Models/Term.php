<?php

declare(strict_types=1);

namespace App\Models;

final class Term extends Model
{
    protected static string $table = 'terms';
    protected static array $columns = ['school_year', 'semester', 'label', 'start_date', 'end_date', 'is_active'];
    protected static array $filters = ['school_year' => 't.school_year', 'semester' => 't.semester', 'is_active' => 't.is_active'];
    protected static array $searchable = ['t.label', 't.school_year'];
    protected static string $orderBy = 't.start_date DESC';

    public static function active(): ?array
    {
        return self::db()->fetch('SELECT * FROM terms WHERE is_active = 1');
    }

    /** Only one active term: switch off the old one, switch on the new one, in one transaction. */
    public static function activate(int $id): void
    {
        self::db()->transaction(function ($db) use ($id) {
            $db->execute('UPDATE terms SET is_active = 0 WHERE is_active = 1 AND id <> ?', [$id]);
            $db->execute('UPDATE terms SET is_active = 1 WHERE id = ?', [$id]);
        });
    }
}
