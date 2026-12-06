<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ConflictCheck;

use App\Services\OccupancyService;

/** The teacher is not teaching (incl. online) or holding another booking at that time. */
final class TeacherIsFree implements ConflictCheck
{
    public function name(): string
    {
        return 'TEACHER';
    }

    public function check(array $req): array
    {
        if (empty($req['teacher_id'])) {
            return [];
        }
        return array_map(
            fn ($c) => ['check' => $this->name()] + $c,
            OccupancyService::teacherConflicts((int) $req['teacher_id'], $req['date'], $req['start_time'], $req['end_time'], $req['ignore_reservation_ids'] ?? [], isset($req['offering_id']) ? (int) $req['offering_id'] : null)
        );
    }
}
