<?php

declare(strict_types=1);

namespace App\Models;

/** The users table (named UserModel so it is not confused with App\Domain\User). */
final class UserModel extends Model
{
    protected static string $table = 'users';
    protected static array $columns = ['email', 'last_name', 'first_name', 'middle_name', 'no_middle_name', 'suffix', 'status'];
    protected static array $filters = ['status' => 't.status', 'year_level' => 'sp.year_level'];
    protected static array $searchable = ['t.email', 't.last_name', 't.first_name', 'sp.student_id'];
    protected static string $orderBy = 't.last_name, t.first_name';

    /** google_sub is deliberately NOT selected — it never leaves the server. */
    protected static function baseSelect(): string
    {
        return "SELECT t.id, t.email, t.last_name, t.first_name, t.middle_name, t.no_middle_name, t.suffix,
                       t.avatar_url, t.status, t.profile_completed_at, t.last_login_at, t.created_at,
                       sp.student_id AS student_number, sp.year_level, sp.student_type, sp.pre_elective_id,
                       (SELECT GROUP_CONCAT(r.code ORDER BY r.id)
                          FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                         WHERE ur.user_id = t.id) AS roles
                  FROM users t
                  LEFT JOIN student_profiles sp ON sp.user_id = t.id";
    }

    /** Replaces a user's roles with the given codes. */
    public static function syncRoles(int $userId, array $codes, ?int $assignedBy): void
    {
        self::db()->transaction(function ($db) use ($userId, $codes, $assignedBy) {
            $db->execute('DELETE FROM user_roles WHERE user_id = ?', [$userId]);
            foreach (array_unique($codes) as $code) {
                $db->run(
                    'INSERT INTO user_roles (user_id, role_id, assigned_by) SELECT ?, id, ? FROM roles WHERE code = ?',
                    [$userId, $assignedBy, $code]
                );
            }
        });
    }

    public static function hasRole(int $userId, string $code): bool
    {
        return (bool) self::db()->fetchValue(
            'SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND r.code = ?',
            [$userId, $code]
        );
    }
}
