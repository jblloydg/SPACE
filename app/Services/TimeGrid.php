<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ValidationException;

/**
 * The 15-minute scheduling grid (leader's decision, Dec 5 2026).
 *
 * Every time in SPACE (meeting slots, bookings, queue, attendance, petition
 * availability) sits on a 15-minute step between the admin-set day start and
 * day end (default 7:00 AM – 10:00 PM). Example: 07:15–08:45 is valid,
 * 07:10 is not. The step is fixed; the From/To of the day are settings.
 *
 * Front-end note: pickers show these steps; typed times snap to the nearest step.
 */
final class TimeGrid
{
    public const STEP_MINUTES = 15;

    public static function dayStart(): string
    {
        return substr(SettingsService::get('schedule_day_start', '07:00') ?? '07:00', 0, 5);
    }

    public static function dayEnd(): string
    {
        return substr(SettingsService::get('schedule_day_end', '22:00') ?? '22:00', 0, 5);
    }

    /** "13:30" or "13:30:00" -> 810 */
    public static function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => 0]);
        return $h * 60 + $m;
    }

    /** 810 -> "13:30" */
    public static function fromMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** On a 15-minute step and inside the school day? */
    public static function isOnGrid(string $time): bool
    {
        $m = self::toMinutes($time);
        return $m % self::STEP_MINUTES === 0
            && $m >= self::toMinutes(self::dayStart())
            && $m <= self::toMinutes(self::dayEnd());
    }

    /** Human message used by the validator. */
    public static function message(): string
    {
        return sprintf('Must be on the 15-minute grid between %s and %s (e.g. 07:15, 08:45).', self::dayStart(), self::dayEnd());
    }

    /**
     * Checks a From–To range: both on the grid and To after From.
     * Throws a 422 with per-field messages.
     */
    public static function assertRange(string $start, string $end, string $startField = 'start_time', string $endField = 'end_time'): void
    {
        $errors = [];
        if (!self::isOnGrid($start)) {
            $errors[$startField][] = self::message();
        }
        if (!self::isOnGrid($end)) {
            $errors[$endField][] = self::message();
        }
        if ($errors === [] && self::toMinutes($end) <= self::toMinutes($start)) {
            $errors[$endField][] = 'End time must be after the start time.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /** All grid times of the day, e.g. ["07:00","07:15",…,"22:00"] (for pickers). */
    public static function steps(): array
    {
        $out = [];
        for ($m = self::toMinutes(self::dayStart()); $m <= self::toMinutes(self::dayEnd()); $m += self::STEP_MINUTES) {
            $out[] = self::fromMinutes($m);
        }
        return $out;
    }

    /** Two ranges overlap when startA < endB AND startB < endA. */
    public static function overlaps(string $startA, string $endA, string $startB, string $endB): bool
    {
        return self::toMinutes($startA) < self::toMinutes($endB) && self::toMinutes($startB) < self::toMinutes($endA);
    }
}
