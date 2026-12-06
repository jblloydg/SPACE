<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ConflictCheck;

use App\Services\OccupancyService;

/** The room has no class (still using it that day) and no active booking at that time. */
final class RoomIsFree implements ConflictCheck
{
    public function name(): string
    {
        return 'ROOM';
    }

    public function check(array $req): array
    {
        return array_map(
            fn ($c) => ['check' => $this->name()] + $c,
            OccupancyService::roomConflicts((int) $req['room_id'], $req['date'], $req['start_time'], $req['end_time'], $req['ignore_reservation_ids'] ?? [])
        );
    }
}
