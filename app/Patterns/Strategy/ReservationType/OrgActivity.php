<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ReservationType;

use App\Domain\User;
use App\Patterns\Strategy\ConflictCheck\RoomIsFree;

/** Org activity / meeting: faculty or a mayor; only the room must be free. */
final class OrgActivity extends ReservationType
{
    public function code(): string
    {
        return 'ORG';
    }

    public function label(): string
    {
        return 'Org activity / meeting';
    }

    public function allowedFor(User $user): bool
    {
        return $user->hasRole('FACULTY') || $user->hasRole('MAYOR') || $user->isAdmin();
    }

    public function validate(User $user, array $data): void
    {
    }

    public function checks(User $user): array
    {
        return [new RoomIsFree()];
    }
}
