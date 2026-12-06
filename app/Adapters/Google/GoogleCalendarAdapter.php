<?php

declare(strict_types=1);

namespace App\Adapters\Google;

use App\Adapters\AdapterException;
use App\Adapters\Contracts\CalendarAdapter;
use App\Adapters\Http;
use App\Core\Env;

/**
 * Writes to ONE shared calendar (GOOGLE_SHARED_CALENDAR_ID) that is shared with
 * the service account ("Make changes to events"). Never users' own calendars.
 */
final class GoogleCalendarAdapter implements CalendarAdapter
{
    private const SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    public function upsertEvent(string $eventId, array $event): void
    {
        $tz = (string) Env::get('APP_TIMEZONE', 'Asia/Manila');
        $payload = [
            'id'          => $eventId,
            'summary'     => $event['summary'],
            'description' => $event['description'] ?? '',
            'location'    => $event['location'] ?? '',
            'start'       => ['dateTime' => str_replace(' ', 'T', $event['start']) . ':00', 'timeZone' => $tz],
            'end'         => ['dateTime' => str_replace(' ', 'T', $event['end']) . ':00', 'timeZone' => $tz],
        ];
        if (!empty($event['recurrence'])) {
            $payload['recurrence'] = array_values($event['recurrence']);
        }
        [$status, $body] = $this->call('PUT', '/events/' . rawurlencode($eventId), $payload);
        if ($status === 404) { // not there yet: create it with our id
            [$status, $body] = $this->call('POST', '/events', $payload);
        }
        if ($status < 200 || $status >= 300) {
            throw new AdapterException("Google Calendar refused $eventId ($status): " . Http::errorText($body));
        }
    }

    public function deleteEvent(string $eventId): void
    {
        [$status, $body] = $this->call('DELETE', '/events/' . rawurlencode($eventId));
        if (!in_array($status, [200, 204, 404, 410], true)) {
            throw new AdapterException("Google Calendar could not delete $eventId ($status): " . Http::errorText($body));
        }
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $calendar = (string) Env::get('GOOGLE_SHARED_CALENDAR_ID', '');
        if ($calendar === '') {
            throw new AdapterException('GOOGLE_SHARED_CALENDAR_ID is not set.');
        }
        $base = rtrim((string) Env::get('GOOGLE_CALENDAR_API_BASE', 'https://www.googleapis.com/calendar/v3'), '/');
        return Http::request($method, "$base/calendars/" . rawurlencode($calendar) . $path,
            ['Authorization' => 'Bearer ' . ServiceAccountToken::get(self::SCOPE)], $body);
    }
}
