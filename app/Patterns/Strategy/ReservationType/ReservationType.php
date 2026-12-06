<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ReservationType;

use App\Core\ValidationException;
use App\Domain\User;
use App\Patterns\Strategy\ConflictCheck\ConflictCheck;
use App\Services\SettingsService;

/**
 * STRATEGY PATTERN — each reservation type has its own rules (CLAUDE.md §4.6):
 * who may book it, which fields it needs, which conflict checks run, and
 * whether the Program Head must approve it. ReservationService asks the
 * strategy instead of using a big switch on the type.
 */
abstract class ReservationType
{
    /** e.g. MAKEUP */
    abstract public function code(): string;

    abstract public function label(): string;

    /** May this person book this type at all? */
    abstract public function allowedFor(User $user): bool;

    /** Extra field checks (e.g. a make-up class needs the offering). Throws 422. */
    abstract public function validate(User $user, array $data): void;

    /** The conflict checks to run (room always; teacher/section for class-related types). @return ConflictCheck[] */
    abstract public function checks(User $user): array;

    /**
     * Program Head approval?
     *  - Global admin switch booking_approval_required = off -> never (every
     *    type is booked straight away; the type/purpose is just the reason).
     *  - On: the types in booking_approval_types wait (default SPECIAL,
     *    DEFENSE, ORG), and a mayor's booking always waits.
     */
    public function needsApproval(User $user): bool
    {
        if (!SettingsService::approvalRequired()) {
            return false;
        }
        if (!$user->hasRole('FACULTY') && !$user->isAdmin()) {
            return true;
        }
        $types = explode(',', SettingsService::get('booking_approval_types', 'SPECIAL,DEFENSE,ORG') ?? '');
        return in_array($this->code(), array_map('trim', $types), true);
    }

    protected function requireField(array $data, string $field, string $message): void
    {
        if (empty($data[$field])) {
            throw new ValidationException([$field => [$message]]);
        }
    }
}
