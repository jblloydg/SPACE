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
            ->applySlotChanges()
            ->applyOverwrites()
            ->applyBlockedDates()
            ->applyTimeStatus()
            ->build();
    }

    /** A teacher's weekly pattern (their claimed offerings). */
    public static function teacherTermSchedule(int $teacherId, ?int $termId = null): Schedule
    {
        return (new ScheduleBuilder())
            ->forTeacher($teacherId)
            ->forTerm($termId)
            ->withTeachingOfferings()
            ->withMeetingSlots()
            ->build();
    }

    /** A teacher's concrete week, with every one-date change applied. */
    public static function teacherWeekSchedule(int $teacherId, string $weekOf, ?int $termId = null): Schedule
    {
        return (new ScheduleBuilder())
            ->forTeacher($teacherId)
            ->forTerm($termId)
            ->forWeekOf($weekOf)
            ->withTeachingOfferings()
            ->withMeetingSlots()
            ->applyReleases()
            ->applySlotChanges()
            ->applyOverwrites()
            ->applyBlockedDates()
            ->applyTimeStatus()
            ->build();
    }
}
