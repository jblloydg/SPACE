<?php

declare(strict_types=1);

namespace App\Adapters\Contracts;

/**
 * The ONE shared IT calendar (CLAUDE.md §8: never the users' own calendars).
 * Real: Google Calendar with a service account. Fake: storage/logs/calendar.log.
 *
 * $event = ['summary', 'description', 'location', 'start' => 'Y-m-d H:i', 'end' => 'Y-m-d H:i',
 *           'recurrence' => ['RRULE:…'] (optional)]
 */
interface CalendarAdapter
{
    /** Create or replace the event with this id (ids: lowercase a-v and 0-9). */
    public function upsertEvent(string $eventId, array $event): void;

    /** Remove it; an event that is already gone is fine. */
    public function deleteEvent(string $eventId): void;
}
