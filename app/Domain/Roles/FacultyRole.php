<?php

declare(strict_types=1);

namespace App\Domain\Roles;

class FacultyRole extends Role
{
    public function code(): string
    {
        return 'FACULTY';
    }

    public function label(): string
    {
        return 'Faculty';
    }

    public function permissions(): array
    {
        return [
            'catalog.view',
            'offerings.claim',     // claim an unclaimed offering
            'joins.confirm',       // only for offerings they teach (checked in service)
            'enrollments.remove',  // only for offerings they teach
            'attendance.take',     // only for offerings they teach
            'schedule.view_any',
            'users.view',
            // Scheduling engine (BE-2)
            'rooms.view',
            'reservations.create',    // book rooms (rules per type: Strategy)
            'reservations.queue',     // wait for a taken slot
            'reservations.overwrite', // take a booked slot (no approval needed)
            'slots.manage_own',       // edit / release / move / online own classes
            'petitions.claim',        // claim an opened petition class
            'attendance.scan',
        ];
    }

    public function dashboard(): string
    {
        return '/faculty';
    }
}
