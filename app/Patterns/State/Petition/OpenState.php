<?php

declare(strict_types=1);

namespace App\Patterns\State\Petition;

/** Collecting signatures. */
final class OpenState extends PetitionState
{
    public function name(): string
    {
        return 'OPEN';
    }

    public function acceptsSignatures(): bool
    {
        return true;
    }

    public function reachThreshold(): string
    {
        return 'THRESHOLD_REACHED';
    }
}
