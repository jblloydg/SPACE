<?php

declare(strict_types=1);

namespace App\Patterns\State\Petition;

/** Enough petitioners; waiting for the Program Head to open the class. Still signable. */
final class ThresholdReachedState extends PetitionState
{
    public function name(): string
    {
        return 'THRESHOLD_REACHED';
    }

    public function acceptsSignatures(): bool
    {
        return true;
    }

    public function reachThreshold(): string
    {
        return 'THRESHOLD_REACHED';
    }

    public function dropBelowThreshold(): string
    {
        return 'OPEN';
    }

    public function open(): string
    {
        return 'OPENED';
    }
}
