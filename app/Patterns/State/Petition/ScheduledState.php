<?php

declare(strict_types=1);

namespace App\Patterns\State\Petition;

/** The class exists in the schedule; petitioners were notified. */
final class ScheduledState extends PetitionState
{
    public function name(): string
    {
        return 'SCHEDULED';
    }

    public function close(): string
    {
        return 'CLOSED';
    }

    public function cancel(): string
    {
        return $this->deny('be cancelled after scheduling (close it instead)');
    }
}
