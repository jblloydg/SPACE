<?php

declare(strict_types=1);

namespace App\Patterns\State\Petition;

use App\Core\HttpException;

/**
 * STATE PATTERN — petition flow (CLAUDE.md §4.12):
 *   OPEN -> THRESHOLD_REACHED -> OPENED -> FACULTY_ASSIGNED -> SCHEDULED -> CLOSED
 *   (OPEN / THRESHOLD_REACHED / OPENED / FACULTY_ASSIGNED) -> CANCELLED ("low demand")
 * Each state class allows only its own moves; anything else is a clear 409.
 * Every method returns the NEW status.
 */
abstract class PetitionState
{
    abstract public function name(): string;

    /** Can students still sign / unsign? */
    public function acceptsSignatures(): bool
    {
        return false;
    }

    public function reachThreshold(): string
    {
        return $this->deny('reach its threshold');
    }

    public function dropBelowThreshold(): string
    {
        return $this->name(); // nothing changes by default
    }

    public function open(): string
    {
        return $this->deny('be opened');
    }

    public function claim(): string
    {
        return $this->deny('be claimed');
    }

    public function confirmClaim(): string
    {
        return $this->deny('have its claim confirmed');
    }

    public function schedule(): string
    {
        return $this->deny('be scheduled');
    }

    public function close(): string
    {
        return $this->deny('be closed');
    }

    public function cancel(): string
    {
        return 'CANCELLED';
    }

    protected function deny(string $what): string
    {
        throw HttpException::conflict(sprintf('A petition that is %s cannot %s.', strtolower(str_replace('_', ' ', $this->name())), $what), 'INVALID_STATUS_CHANGE');
    }

    public static function for(string $status): self
    {
        return match ($status) {
            'OPEN'              => new OpenState(),
            'THRESHOLD_REACHED' => new ThresholdReachedState(),
            'OPENED'            => new OpenedState(),
            'FACULTY_ASSIGNED'  => new FacultyAssignedState(),
            'SCHEDULED'         => new ScheduledState(),
            'CLOSED', 'CANCELLED' => new EndedState($status),
            default             => throw new \LogicException("Unknown petition status $status"),
        };
    }
}
