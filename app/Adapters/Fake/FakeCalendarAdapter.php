<?php

declare(strict_types=1);

namespace App\Adapters\Fake;

use App\Adapters\Contracts\CalendarAdapter;
use App\Adapters\FakeLog;

/**
 * Keeps the "shared calendar" in storage/fake-calendar.json and logs each
 * change to storage/logs/calendar.log, so the sync can be shown offline.
 */
final class FakeCalendarAdapter implements CalendarAdapter
{
    private string $file;

    public function __construct()
    {
        $this->file = __DIR__ . '/../../../storage/fake-calendar.json';
    }

    public function upsertEvent(string $eventId, array $event): void
    {
        $all = $this->load();
        $all[$eventId] = $event;
        $this->save($all);
        FakeLog::write('calendar', "UPSERT $eventId | {$event['start']} - {$event['end']} | {$event['summary']}"
            . (empty($event['recurrence']) ? '' : ' | ' . implode(' ', $event['recurrence'])));
    }

    public function deleteEvent(string $eventId): void
    {
        $all = $this->load();
        unset($all[$eventId]);
        $this->save($all);
        FakeLog::write('calendar', "DELETE $eventId");
    }

    private function load(): array
    {
        return is_file($this->file) ? (json_decode((string) file_get_contents($this->file), true) ?: []) : [];
    }

    private function save(array $all): void
    {
        @file_put_contents($this->file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
