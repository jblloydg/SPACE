<?php

declare(strict_types=1);

namespace App\Patterns\State\Petition;

/** The Program Head opened the class; a teacher may claim it (the Program Head confirms). */
final class OpenedState extends PetitionState
{
    public function name(): string
    {
        return 'OPENED';
    }

    public function claim(): string
    {
        return 'OPENED'; // the claim waits for confirmation
    }

    public function confirmClaim(): string
    {
        return 'FACULTY_ASSIGNED';
    }
}
