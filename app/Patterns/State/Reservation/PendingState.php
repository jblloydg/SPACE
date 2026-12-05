<?php

declare(strict_types=1);

namespace App\Patterns\State\Reservation;

/** Waiting for the Program Head (or for the Scheduled person, on an overwritten slot). */
final class PendingState extends ReservationState
{
    public function name(): string
    {
        return 'PENDING';
    }

    public function approve(): string
    {
        return 'APPROVED';
    }

    public function reject(): string
    {
        return 'REJECTED';
    }

    public function cancel(): string
    {
        return 'CANCELLED';
    }

    public function isActive(): bool
    {
        return true;
    }
}
