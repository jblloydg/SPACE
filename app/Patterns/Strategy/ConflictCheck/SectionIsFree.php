<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ConflictCheck;

use App\Services\OccupancyService;

/** The section has no other class (incl. online) or booking at that time. */
final class SectionIsFree implements ConflictCheck
{
    public function name(): string
    {
        return 'SECTION';
    }

    public function check(array $req): array
    {
        if (empty($req['section_id'])) {
            return [];
        }
        return array_map(
            fn ($c) => ['check' => $this->name()] + $c,
            OccupancyService::sectionConflicts((int) $req['section_id'], $req['date'], $req['start_time'], $req['end_time'], $req['ignore_reservation_ids'] ?? [], isset($req['offering_id']) ? (int) $req['offering_id'] : null)
        );
    }
}
