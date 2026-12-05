<?php

declare(strict_types=1);

namespace App\Domain\Roles;

class ProgramHeadRole extends FacultyRole
{
    public function code(): string
    {
        return 'PROGRAM_HEAD';
    }

    public function label(): string
    {
        return 'Program Head';
    }

    public function permissions(): array
    {
        return array_merge(parent::permissions(), [
            'terms.manage',
            'pre_electives.manage',
            'subjects.manage',
            'sections.manage',
            'offerings.assign',
            'meeting_slots.manage',
            'attendance.view_any',
            'audit.view',
            // Scheduling engine (BE-2)
            'reservations.approve',   // approve special class / defense / org bookings
            'reports.view',           // dashboards: who is teaching, loads, room usage
            'petitions.manage',       // open petition classes, confirm claims
            'announcements.manage',
        ]);
    }

    public function dashboard(): string
    {
        return '/program-head';
    }
}
