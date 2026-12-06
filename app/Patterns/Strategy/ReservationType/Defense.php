<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ReservationType;

use App\Domain\User;
use App\Patterns\Strategy\ConflictCheck\RoomIsFree;
use App\Patterns\Strategy\ConflictCheck\TeacherIsFree;

/** Defense / presentation: booked by faculty; the room and the teacher must be free. */
final class Defense extends ReservationType
{
    public function code(): string
    {
        return 'DEFENSE';
    }

    public function label(): string
    {
        return 'Defense / presentation';
    }

    public function allowedFor(User $user): bool
    {
        return $user->hasRole('FACULTY') || $user->isAdmin();
    }

    public function validate(User $user, array $data): void
    {
    }

    public function checks(User $user): array
    {
        return [new RoomIsFree(), new TeacherIsFree()];
    }
}
