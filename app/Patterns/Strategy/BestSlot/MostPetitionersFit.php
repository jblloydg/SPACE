<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\BestSlot;

use App\Services\TimeGrid;

/**
 * Tries every start time on the 15-minute grid, Monday–Saturday, and counts how
 * many petitioners are free for the whole class length at that time. The
 * slots that fit the most people win (earlier in the week/day breaks ties).
 */
final class MostPetitionersFit implements BestSlotStrategy
{
    public function rank(array $availability, int $minutes, int $limit = 3): array
    {
        $dayStart = TimeGrid::toMinutes(TimeGrid::dayStart());
        $dayEnd = TimeGrid::toMinutes(TimeGrid::dayEnd());
        $slots = [];
        for ($day = 1; $day <= 6; $day++) {
            for ($m = $dayStart; $m + $minutes <= $dayEnd; $m += TimeGrid::STEP_MINUTES) {
                $fits = 0;
                foreach ($availability as $windows) {
                    foreach ($windows as [$d, $from, $to]) {
                        if ((int) $d === $day && TimeGrid::toMinutes($from) <= $m && TimeGrid::toMinutes($to) >= $m + $minutes) {
                            $fits++;
                            break; // count each petitioner once
                        }
                    }
                }
                if ($fits > 0) {
                    $slots[] = ['day_of_week' => $day, 'start_time' => TimeGrid::fromMinutes($m), 'end_time' => TimeGrid::fromMinutes($m + $minutes), 'fits' => $fits];
                }
            }
        }
        usort($slots, static fn ($a, $b) => [$b['fits'], $a['day_of_week'], $a['start_time']] <=> [$a['fits'], $b['day_of_week'], $b['start_time']]);
        // Keep distinct starts (not 08:00, 08:15, 08:30 of the same block).
        $picked = [];
        foreach ($slots as $s) {
            foreach ($picked as $p) {
                if ($p['day_of_week'] === $s['day_of_week'] && abs(TimeGrid::toMinutes($p['start_time']) - TimeGrid::toMinutes($s['start_time'])) < $minutes) {
                    continue 2;
                }
            }
            $picked[] = $s;
            if (count($picked) >= $limit) {
                break;
            }
        }
        return $picked;
    }
}
