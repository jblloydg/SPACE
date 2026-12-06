<?php

declare(strict_types=1);

namespace App\Patterns\Observer\Observers;

use App\Core\Database;
use App\Patterns\Observer\BestEffort;
use App\Patterns\Observer\EventBus;
use App\Patterns\Observer\Observer;
use App\Services\CalendarSyncService;
use Throwable;

/**
 * Keeps the shared IT calendar in step with approved bookings and scheduled
 * petition classes (CLAUDE.md §8), after the change is saved. Anything that fails
 * is retried by the once-a-minute housekeeping (CalendarSyncService::reconcile()).
 */
final class CalendarSyncObserver implements Observer, BestEffort
{
    public function update(string $event, array $data): void
    {
        Database::getInstance()->afterCommit(function () use ($event, $data): void {
            try {
                if ($event === 'reservation.changed') {
                    foreach (array_unique(array_map('intval', $data['ids'] ?? [])) as $id) {
                        CalendarSyncService::syncReservation($id);
                    }
                } elseif ($event === 'petition.changed') {
                    CalendarSyncService::syncPetition((int) $data['id']);
                }
            } catch (Throwable $e) {
                EventBus::logFailure($this, $event, $e);
            }
        });
    }
}
