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
    private const EDITABLE = [
        'student_id_pattern', 'student_id_example', 'default_signup_role',
        // Scheduling engine (BE-2), see database/seeds/002_scheduling_seed.sql
        'schedule_day_start', 'schedule_day_end', 'booking_min_lead_minutes', 'booking_max_minutes',
        'booking_approval_required', 'email_notifications', 'booking_approval_types', 'slot_lock_seconds', 'petition_min_default', 'qr_late_after_minutes',
        'api_rate_limit_per_minute',
    ];

    /** Whole-number settings and their allowed range. */
    private const NUMBERS = [
        'booking_min_lead_minutes'  => [0, 10080],
        'booking_max_minutes'       => [15, 900],
        'slot_lock_seconds'         => [30, 300],
        'petition_min_default'      => [1, 500],
        'qr_late_after_minutes'     => [0, 120],
        'api_rate_limit_per_minute' => [10, 10000],
    ];

    /** Do bookings of the approval types wait for the Program Head? (global admin switch, default on) */
    public static function approvalRequired(): bool
    {
        return self::get('booking_approval_required', '1') !== '0';
    }

    /** Typed getter for the whole-number settings above. */
    public static function int(string $key, int $default): int
    {
        $value = self::get($key);
        return is_numeric($value) ? (int) $value : $default;
    }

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
        if (isset(self::NUMBERS[$key])) {
            [$lo, $hi] = self::NUMBERS[$key];
            if (!preg_match('/^\d+$/', $value) || (int) $value < $lo || (int) $value > $hi) {
                throw new ValidationException([$key => ["Must be a whole number between $lo and $hi."]]);
            }
        }
        if (in_array($key, ['schedule_day_start', 'schedule_day_end'], true)) {
            if (!preg_match('/^([01]\d|2[0-3]):(00|15|30|45)$/', $value)) {
                throw new ValidationException([$key => ['Must be a time on a 15-minute step, e.g. 07:00.']]);
            }
            $start = $key === 'schedule_day_start' ? $value : (self::get('schedule_day_start') ?? '07:00');
            $end = $key === 'schedule_day_end' ? $value : (self::get('schedule_day_end') ?? '22:00');
            if ($end <= $start) {
                throw new ValidationException([$key => ['The day must end after it starts.']]);
            }
        }
        if (in_array($key, ['booking_approval_required', 'email_notifications'], true)) {
            // On/off switch: store it as '1' or '0' whatever the admin page sends.
            $on = ['1', 'true', 'on', 'yes'];
            $off = ['0', 'false', 'off', 'no'];
            $v = strtolower($value);
            if (!in_array($v, array_merge($on, $off), true)) {
                throw new ValidationException([$key => ['Must be on (1) or off (0).']]);
            }
            $value = in_array($v, $on, true) ? '1' : '0';
        }
        if ($key === 'booking_approval_types') {
            $types = array_filter(array_map('trim', explode(',', strtoupper($value))));
            if (array_diff($types, ['MAKEUP', 'SPECIAL', 'DEFENSE', 'REVIEW', 'ORG']) !== []) {
                throw new ValidationException([$key => ['Use a comma-separated list of: MAKEUP, SPECIAL, DEFENSE, REVIEW, ORG.']]);
            }
            $value = implode(',', $types);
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
