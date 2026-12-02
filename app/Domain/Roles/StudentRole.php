<?php

declare(strict_types=1);

namespace App\Domain\Roles;

class StudentRole extends Role
{
    public function code(): string
    {
        return 'STUDENT';
    }

    public function label(): string
    {
        return 'Student';
    }

    public function permissions(): array
    {
        return [
            'catalog.view',        // see terms, sections, subjects, offerings
            'joins.request',       // ask to join a section/offering
            'schedule.view_own',
            'attendance.view_own',
            'profile.edit_own',
        ];
    }

    public function dashboard(): string
    {
        return '/student';
    }
}
