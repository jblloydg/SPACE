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
        ];
    }

    public function dashboard(): string
    {
        return '/faculty';
    }
}
