<?php

declare(strict_types=1);

namespace App\Services;

/**
 * The "Director" part of the Builder pattern: knows the ORDER of steps for
 * common schedule types, so callers don't have to.
 */
final class ScheduleDirector
{
    /** Weekly pattern for the whole term (no releases/overwrites). */
    public static function termSchedule(int $studentId, ?int $termId = null): Schedule
    {
        return (new ScheduleBuilder())
            ->forStudent($studentId)
            ->forTerm($termId)
            ->withEnrollments()
            ->withMeetingSlots()
            ->build();
    }

    /** One concrete week, with released and moved classes applied. */
    public static function weekSchedule(int $studentId, string $weekOf, ?int $termId = null): Schedule
    {
        return (new ScheduleBuilder())
            ->forStudent($studentId)
            ->forTerm($termId)
            ->forWeekOf($weekOf)
            ->withEnrollments()
            ->withMeetingSlots()
            ->applyReleases()
            ->applyOverwrites()
            ->build();
    }
}
