<?php

declare(strict_types=1);

namespace App\Domain\Roles;

/** Batch advisers are faculty members with section-management powers. */
class BatchAdviserRole extends FacultyRole
{
    public function code(): string
    {
        return 'BATCH_ADVISER';
    }

    public function label(): string
    {
        return 'Batch Adviser';
    }

    public function permissions(): array
    {
        return array_merge(parent::permissions(), [
            'sections.manage',
            'offerings.assign',     // attach a subject to a section
            'offerings.reassign',   // change the teacher of an offering
            'meeting_slots.manage',
            'enrollments.manage',   // add a student directly
            'attendance.view_any',
        ]);
    }

    public function dashboard(): string
    {
        return '/adviser';
    }
}
