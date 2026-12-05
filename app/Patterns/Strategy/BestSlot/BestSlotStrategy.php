<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\BestSlot;

/**
 * STRATEGY PATTERN — how to pick the best time for a petition class
 * (CLAUDE.md §4.12: "best slot fits 22 of 27"). Another rule (e.g. prefer
 * afternoons) can be added as a new class without touching PetitionService.
 */
interface BestSlotStrategy
{
    /**
     * @param array $availability one list per petitioner: [[day_of_week, "HH:MM", "HH:MM"], ...]
     * @param int   $minutes      class length
     * @return array top slots: [{day_of_week, start_time, end_time, fits}]
     */
    public function rank(array $availability, int $minutes, int $limit = 3): array;
}
