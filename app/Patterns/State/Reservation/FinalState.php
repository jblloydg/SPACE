<?php

declare(strict_types=1);

namespace App\Patterns\State\Reservation;

/** REJECTED, COMPLETED, CANCELLED, OVERWRITTEN: nothing more can happen. */
final class FinalState extends ReservationState
{
    public function __construct(private string $status)
    {
    }

    public function name(): string
    {
        return $this->status;
    }
}
