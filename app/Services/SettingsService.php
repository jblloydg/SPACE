<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;

/** Reads/writes the admin-configurable `settings` table. */
final class SettingsService
{
    private static ?array $cache = null;

    /** Keys an admin may change through the API, with a validator for each. */
    private const EDITABLE = ['student_id_pattern', 'student_id_example', 'default_signup_role'];

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = Database::getInstance()->fetchAll('SELECT setting_key, setting_value FROM settings');
            self::$cache = array_column($rows, 'setting_value', 'setting_key');
        }
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, string $value, ?int $userId): void
    {
        if (!in_array($key, self::EDITABLE, true)) {
            throw new ValidationException([$key => ['This setting cannot be changed.']]);
        }
        if ($key === 'student_id_pattern' && self::compilePattern($value) === null) {
            throw new ValidationException(['student_id_pattern' => ['Not a valid regular expression.']]);
        }
        if ($key === 'default_signup_role' && !in_array($value, ['STUDENT', ''], true)) {
            throw new ValidationException(['default_signup_role' => ['Only STUDENT (or empty for "no role until admin assigns") is allowed.']]);
        }
        $old = self::get($key);
        Database::getInstance()->execute(
            'INSERT INTO settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)',
            [$key, $value, $userId]
        );
        self::$cache = null;
        AuditLogger::log(AuditLogger::SETTING_CHANGE, 'setting', null, ['key' => $key, 'old' => $old, 'new' => $value]);
    }

    /**
     * Turns the admin's pattern (e.g. ^[0-9]{4}-[0-9]{4}$) into a PHP regex.
     * Returns null if the pattern is invalid. "~" is used as the delimiter.
     */
    public static function compilePattern(string $pattern): ?string
    {
        $regex = '~' . str_replace('~', '\~', $pattern) . '~u';
        set_error_handler(static fn () => true); // silence warnings from bad patterns
        $ok = preg_match($regex, '') !== false;
        restore_error_handler();
        return $ok ? $regex : null;
    }

    /** Checks a Student ID against the configured format. */
    public static function studentIdMatches(string $studentId): bool
    {
        $regex = self::compilePattern(self::get('student_id_pattern', '^.+$'));
        return $regex !== null && preg_match($regex, $studentId) === 1;
    }
}
