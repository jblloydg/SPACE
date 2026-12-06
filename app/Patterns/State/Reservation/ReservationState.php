<?php

declare(strict_types=1);

namespace App\Patterns\State\Reservation;

use App\Core\HttpException;

/**
 * STATE PATTERN — what a reservation may do depends on its status
 * (CLAUDE.md §4.6): PENDING -> APPROVED | REJECTED ; APPROVED -> COMPLETED ;
 * PENDING/APPROVED -> CANCELLED | OVERWRITTEN.
 *
 * Each state class answers the allowed moves; a wrong move (e.g. approving
 * a cancelled booking) gets a clear 409 instead of an if/else maze.
 * Every method returns the NEW status.
 */
abstract class ReservationState
{
    abstract public function name(): string;

    public function approve(): string
    {
        return $this->deny('approved');
    }

    public function reject(): string
    {
        return $this->deny('rejected');
    }

    public function cancel(): string
    {
        return $this->deny('cancelled');
    }

    public function complete(): string
    {
        return $this->deny('completed');
    }

    /** Is the slot still held (counts as busy)? */
    public function isActive(): bool
    {
        return false;
    }

    protected function deny(string $verb): string
    {
        throw HttpException::conflict(
            sprintf('A %s reservation cannot be %s.', strtolower($this->name()), $verb),
            'INVALID_STATUS_CHANGE'
        );
    }

    public static function for(string $status): self
    {
        return match ($status) {
            'PENDING'     => new PendingState(),
            'APPROVED'    => new ApprovedState(),
            'REJECTED'    => new FinalState('REJECTED'),
            'COMPLETED'   => new FinalState('COMPLETED'),
            'CANCELLED'   => new FinalState('CANCELLED'),
            'OVERWRITTEN' => new FinalState('OVERWRITTEN'),
            default       => throw new \LogicException("Unknown reservation status $status"),
        };
    }
}
