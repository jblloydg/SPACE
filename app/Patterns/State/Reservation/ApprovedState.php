<?php

declare(strict_types=1);

namespace App\Patterns\State\Reservation;

/** Holds the room. Can still be cancelled, or completes after its end time. */
final class ApprovedState extends ReservationState
{
    public function name(): string
    {
        return 'APPROVED';
    }

    public function cancel(): string
    {
        return 'CANCELLED';
    }

    public function complete(): string
    {
        return 'COMPLETED';
    }

    public function isActive(): bool
    {
        return true;
    }
}
