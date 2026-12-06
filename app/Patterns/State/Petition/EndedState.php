<?php

declare(strict_types=1);

namespace App\Patterns\State\Petition;

/** CLOSED or CANCELLED: nothing more can happen. */
final class EndedState extends PetitionState
{
    public function __construct(private string $status)
    {
    }

    public function name(): string
    {
        return $this->status;
    }

    public function cancel(): string
    {
        return $this->deny('be cancelled');
    }
}
