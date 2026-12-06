<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\Adapters;
use App\Core\Database;
use App\Patterns\Strategy\ReservationType\ReservationTypes;
use DateTimeImmutable;
use Throwable;

/**
 * The ONE shared IT calendar (CLAUDE.md §8): approved bookings and classes made
 * from petitions. Never users' own calendars.
 *
 *   syncReservation($id)  called by CalendarSyncObserver right after a booking changes
 *   syncPetition($id)     called when a petition class is scheduled / changed
 *   reconcile()           once a minute (HousekeepingService): adds what is missing,
 *                         removes what no longer belongs, retries failures
 *
 * `calendar_events` remembers what was sent (md5 of the event), so nothing is
 * sent twice and a Google outage is simply retried later.
 */
final class CalendarSyncService
{
    private const LIMIT_PER_RUN = 25;

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /** Add / update / remove the calendar event of one booking. Returns ADDED|UPDATED|REMOVED|SAME|FAILED|NONE. */
    public static function syncReservation(int $id): string
    {
        $event = self::reservationEvent($id);
        return $event === null
            ? self::remove('RESERVATION', $id)
            : self::put('RESERVATION', $id, 'spaceres' . $id, $event);
    }

    /** Weekly events for the class a petition became (CLAUDE.md §4.12: petitioners and the shared calendar know). */
    public static function syncPetition(int $petitionId): array
    {
        $p = self::db()->fetch('SELECT status, offering_id FROM petitions WHERE id = ?', [$petitionId]);
        $out = [];
        if ($p === null || $p['offering_id'] === null) {
            return $out;
        }
        foreach (self::db()->fetchAll('SELECT id FROM meeting_slots WHERE offering_id = ?', [$p['offering_id']]) as $s) {
            $event = in_array($p['status'], ['SCHEDULED', 'CLOSED'], true) ? self::petitionSlotEvent((int) $s['id']) : null;
            $out[(int) $s['id']] = $event === null
                ? self::remove('PETITION_SLOT', (int) $s['id'])
                : self::put('PETITION_SLOT', (int) $s['id'], 'spacepet' . $s['id'], $event);
        }
        return $out;
    }

    /** Bring the calendar in line with the database (today onward). Returns counts per result. */
    public static function reconcile(): array
    {
        $db = self::db();
        $counts = ['ADDED' => 0, 'UPDATED' => 0, 'REMOVED' => 0, 'FAILED' => 0];
        $todo = [];
        // 1. bookings that should be on it (not yet, changed, or failed before)
        foreach ($db->fetchAll(
            "SELECT r.id, ce.payload_hash, ce.last_error
               FROM reservations r
               LEFT JOIN calendar_events ce ON ce.source_type = 'RESERVATION' AND ce.source_id = r.id
              WHERE r.status IN ('APPROVED','COMPLETED') AND r.reservation_date >= CURDATE()
                AND (ce.id IS NULL OR ce.payload_hash IS NULL OR ce.last_error IS NOT NULL)
              ORDER BY r.reservation_date, r.start_time LIMIT " . self::LIMIT_PER_RUN
        ) as $r) {
            $todo[] = ['RESERVATION', (int) $r['id']];
        }
        // 2. events whose booking is gone / cancelled / overwritten
        foreach ($db->fetchAll(
            "SELECT ce.source_id FROM calendar_events ce
               LEFT JOIN reservations r ON r.id = ce.source_id
              WHERE ce.source_type = 'RESERVATION' AND (r.id IS NULL OR r.status NOT IN ('APPROVED','COMPLETED'))
              LIMIT " . self::LIMIT_PER_RUN
        ) as $r) {
            $todo[] = ['RESERVATION', (int) $r['source_id']];
        }
        foreach ($todo as [, $id]) {
            $result = self::syncReservation($id);
            if (isset($counts[$result])) {
                $counts[$result]++;
            }
        }
        // 3. petition classes
        foreach ($db->fetchAll(
            "SELECT DISTINCT p.id FROM petitions p
               JOIN meeting_slots ms ON ms.offering_id = p.offering_id
               LEFT JOIN calendar_events ce ON ce.source_type = 'PETITION_SLOT' AND ce.source_id = ms.id
              WHERE p.status IN ('SCHEDULED','CLOSED') AND (ce.id IS NULL OR ce.payload_hash IS NULL OR ce.last_error IS NOT NULL)
              LIMIT " . self::LIMIT_PER_RUN
        ) as $p) {
            foreach (self::syncPetition((int) $p['id']) as $result) {
                if (isset($counts[$result])) {
                    $counts[$result]++;
                }
            }
        }
        foreach ($db->fetchAll(
            "SELECT ce.source_id FROM calendar_events ce LEFT JOIN meeting_slots ms ON ms.id = ce.source_id
              WHERE ce.source_type = 'PETITION_SLOT' AND ms.id IS NULL LIMIT " . self::LIMIT_PER_RUN
        ) as $orphan) {
            if (self::remove('PETITION_SLOT', (int) $orphan['source_id']) === 'REMOVED') {
                $counts['REMOVED']++;
            }
        }
        return $counts;
    }

    /** Numbers for the admin integrations page. */
    public static function status(): array
    {
        $row = self::db()->fetch(
            "SELECT COUNT(*) AS total, SUM(last_error IS NULL AND payload_hash IS NOT NULL) AS synced,
                    SUM(last_error IS NOT NULL) AS failing, MAX(synced_at) AS last_synced_at FROM calendar_events"
        );
        $errors = self::db()->fetchAll('SELECT event_id, last_error, updated_at FROM calendar_events WHERE last_error IS NOT NULL ORDER BY updated_at DESC LIMIT 5');
        return [
            'events'         => (int) $row['total'],
            'synced'         => (int) $row['synced'],
            'failing'        => (int) $row['failing'],
            'last_synced_at' => $row['last_synced_at'],
            'recent_errors'  => $errors,
        ];
    }

    // ---------------------------------------------------------------- events

    private static function reservationEvent(int $id): ?array
    {
        $r = self::db()->fetch(
            "SELECT r.*, rm.code AS room_code, rm.name AS room_name, sub.code AS subject_code, s.code AS section_code,
                    u.first_name, u.middle_name, u.last_name, u.suffix
               FROM reservations r
               JOIN rooms rm ON rm.id = r.room_id
               JOIN users u ON u.id = r.requested_by
               LEFT JOIN offerings o ON o.id = r.offering_id
               LEFT JOIN subjects sub ON sub.id = o.subject_id
               LEFT JOIN sections s ON s.id = COALESCE(r.section_id, o.section_id)
              WHERE r.id = ?",
            [$id]
        );
        if ($r === null || !in_array($r['status'], ['APPROVED', 'COMPLETED'], true)) {
            return null;
        }
        $label = ReservationTypes::for($r['type'])->label();
        $who = ($r['source'] === 'DIRECT' ? 'Reserved · ' : 'Scheduled · ') . NameFormatter::firstLast($r);
        $class = trim(($r['subject_code'] ?? '') . ' ' . ($r['section_code'] ?? ''));
        return [
            'summary'     => "{$r['room_code']} · $label" . ($class !== '' ? " · $class" : ''),
            'description' => trim(($r['purpose'] ?? '') . "\n$who\nSPACE booking #{$r['id']}"),
            'location'    => trim("{$r['room_code']} {$r['room_name']}"),
            'start'       => $r['reservation_date'] . ' ' . substr($r['start_time'], 0, 5),
            'end'         => $r['reservation_date'] . ' ' . substr($r['end_time'], 0, 5),
        ];
    }

    private static function petitionSlotEvent(int $slotId): ?array
    {
        $s = self::db()->fetch(
            "SELECT ms.*, t.start_date, t.end_date, sub.code AS subject_code, sub.title AS subject_title, sec.code AS section_code,
                    rm.code AS room_code, rm.name AS room_name
               FROM meeting_slots ms
               JOIN offerings o ON o.id = ms.offering_id
               JOIN sections sec ON sec.id = o.section_id
               JOIN terms t ON t.id = sec.term_id
               JOIN subjects sub ON sub.id = o.subject_id
               LEFT JOIN rooms rm ON rm.id = ms.room_id
              WHERE ms.id = ?",
            [$slotId]
        );
        if ($s === null) {
            return null;
        }
        $first = new DateTimeImmutable(max($s['start_date'], date('Y-m-d')));
        $first = $first->modify('+' . (((int) $s['day_of_week'] - (int) $first->format('N') + 7) % 7) . ' days');
        $until = (new DateTimeImmutable($s['end_date']))->format('Ymd') . 'T235959Z';
        return [
            'summary'     => "Petition class · {$s['subject_code']} {$s['subject_title']}",
            'description' => "Class opened from a petition ({$s['section_code']}).",
            'location'    => trim(($s['room_code'] ?? '') . ' ' . ($s['room_name'] ?? '')),
            'start'       => $first->format('Y-m-d') . ' ' . substr($s['start_time'], 0, 5),
            'end'         => $first->format('Y-m-d') . ' ' . substr($s['end_time'], 0, 5),
            'recurrence'  => ["RRULE:FREQ=WEEKLY;UNTIL=$until"],
        ];
    }

    // ---------------------------------------------------------------- sending

    private static function put(string $type, int $sourceId, string $eventId, array $event): string
    {
        $db = self::db();
        $hash = md5(json_encode($event));
        $row = $db->fetch('SELECT * FROM calendar_events WHERE source_type = ? AND source_id = ?', [$type, $sourceId]);
        if ($row !== null && $row['payload_hash'] === $hash && $row['last_error'] === null) {
            return 'SAME';
        }
        try {
            Adapters::calendar()->upsertEvent($eventId, $event);
            $error = null;
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 255);
        }
        $db->execute(
            'INSERT INTO calendar_events (source_type, source_id, event_id, payload_hash, synced_at, last_error) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE payload_hash = VALUES(payload_hash), synced_at = VALUES(synced_at), last_error = VALUES(last_error)',
            [$type, $sourceId, $eventId, $error === null ? $hash : null, $error === null ? date('Y-m-d H:i:s') : null, $error]
        );
        if ($error !== null) {
            return 'FAILED';
        }
        return $row === null ? 'ADDED' : 'UPDATED';
    }

    private static function remove(string $type, int $sourceId): string
    {
        $db = self::db();
        $row = $db->fetch('SELECT * FROM calendar_events WHERE source_type = ? AND source_id = ?', [$type, $sourceId]);
        if ($row === null) {
            return 'NONE';
        }
        try {
            Adapters::calendar()->deleteEvent($row['event_id']);
        } catch (Throwable $e) {
            $db->execute('UPDATE calendar_events SET last_error = ? WHERE id = ?', [mb_substr('delete: ' . $e->getMessage(), 0, 255), $row['id']]);
            return 'FAILED';
        }
        $db->execute('DELETE FROM calendar_events WHERE id = ?', [$row['id']]);
        return 'REMOVED';
    }
}
