<?php

declare(strict_types=1);

namespace App\Patterns\State\Petition;

/** A teacher is confirmed; the class gets a room and time through the normal conflict check. */
final class FacultyAssignedState extends PetitionState
{
    public function name(): string
    {
        return 'FACULTY_ASSIGNED';
    }

    public function schedule(): string
    {
        return 'SCHEDULED';
    }
}
