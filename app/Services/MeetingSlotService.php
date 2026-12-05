<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;
use App\Domain\UserFactory;
use DateTimeImmutable;

/**
 * The weekly default schedule of a class (CLAUDE.md §4.3), and what a
 * permanent change to it means for everything else.
 *
 *  assertWeeklyFree(): the room, the teacher and the section must all be free
 *                      every week at that day/time (§4.6 conflict check, weekly).
 *  afterSave():        a permanent room/day/time change
 *                       - tells the enrolled students (§4.5, objective 6),
 *                       - gives the old room's future slots to the queue,
 *                       - for future dates where the new room already has a
 *                         one-off booking, the class waits in the queue for that
 *                         date (leader's toggle rule, Dec 5 round 2): the room
 *                         keeps showing the current holder, the queue shows the
 *                         schedule owner, and the class comes back when it frees up.
 *  afterDelete():      the removed class's room goes to the queue.
 */
final class MeetingSlotService
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    /** 409 when the room, the teacher or the section already has a class at that weekly time. */
    public static function assertWeeklyFree(array $slot, int $termId, ?int $ignoreSlotId): void
    {
        $start = self::hms((string) $slot['start_time']);
        $end = self::hms((string) $slot['end_time']);
        $base = "SELECT ms.id, s.code AS section_code, sub.code AS subject_code, ms.start_time, ms.end_time
                   FROM meeting_slots ms
                   JOIN offerings o ON o.id = ms.offering_id
                   JOIN sections s ON s.id = o.section_id
                   JOIN subjects sub ON sub.id = o.subject_id
                  WHERE ms.day_of_week = ? AND s.term_id = ? AND ms.start_time < ? AND ? < ms.end_time AND ms.id <> ?";
        $params = [(int) $slot['day_of_week'], $termId, $end, $start, $ignoreSlotId ?? 0];
        $offering = self::db()->fetch('SELECT id, section_id, teacher_id FROM offerings WHERE id = ?', [$slot['offering_id']]);

        $checks = [];
        if (!empty($slot['room_id'])) {
            $checks['ROOM'] = [' AND ms.room_id = ?', (int) $slot['room_id'], 'The room is already used by'];
        }
        if (!empty($offering['teacher_id'])) {
            $checks['TEACHER'] = [' AND o.teacher_id = ?', (int) $offering['teacher_id'], 'The teacher already teaches'];
        }
        $checks['SECTION'] = [' AND o.section_id = ?', (int) $offering['section_id'], 'The section already has'];

        foreach ($checks as $check => [$sql, $value, $message]) {
            $clash = self::db()->fetch($base . $sql . ' LIMIT 1', array_merge($params, [$value]));
            if ($clash !== null) {
                throw HttpException::conflict(
                    sprintf('%s %s %s from %s to %s.', $message, $clash['section_code'], $clash['subject_code'],
                        substr($clash['start_time'], 0, 5), substr($clash['end_time'], 0, 5)),
                    'WEEKLY_CONFLICT',
                    ['check' => $check, 'meeting_slot_id' => (int) $clash['id']]
                );
            }
        }
    }

    /**
     * Runs after a slot was created ($before = null) or changed.
     * Returns {notified, queued_dates[]} for the API response.
     */
    public static function afterSave(User $by, ?array $before, int $slotId): array
    {
        $db = self::db();
        $after = self::load($slotId);
        $moved = $before !== null && (
            (int) $before['day_of_week'] !== (int) $after['day_of_week']
            || self::hms($before['start_time']) !== self::hms($after['start_time'])
            || self::hms($before['end_time']) !== self::hms($after['end_time'])
            || (int) ($before['room_id'] ?? 0) !== (int) ($after['room_id'] ?? 0)
        );
        if ($before !== null && !$moved) {
            return ['notified' => 0, 'queued_dates' => []];
        }

        // 1. The old weekly room/time is free from now on: the queue gets it.
        if ($before !== null && $before['room_id'] !== null) {
            foreach (self::futureDates($before) as $d) {
                QueueService::promote((int) $before['room_id'], $d);
            }
        }

        // 2. Dates where the new room is already booked: the class waits in the queue.
        $queued = [];
        if ($after['room_id'] !== null) {
            $owner = $after['teacher_id'] !== null ? (UserFactory::fromId((int) $after['teacher_id']) ?? $by) : $by;
            foreach (self::futureDates($after) as $d) {
                $taken = OccupancyService::reservationsIn((int) $after['room_id'], $d, substr($after['start_time'], 0, 5), substr($after['end_time'], 0, 5));
                if ($taken === []) {
                    continue;
                }
                if (!$db->fetchValue('SELECT 1 FROM slot_releases WHERE meeting_slot_id = ? AND release_date = ?', [$slotId, $d])) {
                    $db->insert(
                        'INSERT INTO slot_releases (meeting_slot_id, release_date, reason, released_by) VALUES (?, ?, ?, ?)',
                        [$slotId, $d, 'Room booked that day; waiting in the queue', $by->id]
                    );
                }
                QueueService::joinForClass($owner, $after, $d);
                $queued[] = $d;
            }
            if ($queued !== [] && $after['teacher_id'] !== null) {
                NotificationService::notify((int) $after['teacher_id'], 'CLASS_QUEUED',
                    "{$after['subject_code']}: room booked on " . count($queued) . ' date(s)',
                    'The class waits in the queue on ' . implode(', ', $queued) . ' and comes back on when the room frees up.',
                    '/me/timetable');
            }
        }

        // 3. Tell the class about a permanent change (§4.5).
        $notified = 0;
        if ($before !== null) {
            $students = array_column($db->fetchAll("SELECT student_id FROM enrollments WHERE offering_id = ? AND status = 'ACTIVE'", [$after['offering_id']]), 'student_id');
            $from = ScheduleBuilder::dayName((int) $before['day_of_week']) . ' ' . substr($before['start_time'], 0, 5) . ' ' . ($before['room_code'] ?? 'no room');
            $to = ScheduleBuilder::dayName((int) $after['day_of_week']) . ' ' . substr($after['start_time'], 0, 5) . ' ' . ($after['room_code'] ?? 'no room');
            NotificationService::notifyMany($students, 'SCHEDULE_CHANGED', "{$after['subject_code']} schedule changed", "From $from to $to (every week).", '/me/schedule');
            $notified = count($students);
            AuditLogger::log(AuditLogger::SLOT_CHANGE, 'meeting_slot', $slotId, ['permanent' => true, 'from' => $from, 'to' => $to]);
        }
        return ['notified' => $notified, 'queued_dates' => $queued];
    }

    /** Before a slot is deleted: its future room time goes to the queue (call after deleting, with the old row). */
    public static function afterDelete(array $before): void
    {
        if ($before['room_id'] === null) {
            return;
        }
        foreach (self::futureDates($before) as $d) {
            QueueService::promote((int) $before['room_id'], $d);
        }
    }

    /** Slot row with what the rules above need. */
    public static function load(int $slotId): array
    {
        return self::db()->fetch(
            'SELECT ms.*, o.section_id, o.teacher_id, s.term_id, sub.code AS subject_code, r.code AS room_code
               FROM meeting_slots ms
               JOIN offerings o ON o.id = ms.offering_id
               JOIN sections s ON s.id = o.section_id
               JOIN subjects sub ON sub.id = o.subject_id
               LEFT JOIN rooms r ON r.id = ms.room_id
              WHERE ms.id = ?',
            [$slotId]
        ) ?? throw HttpException::notFound('Meeting slot');
    }

    /** Today (or later) up to the term's end, on the slot's weekday. */
    private static function futureDates(array $slot): array
    {
        $term = self::db()->fetch('SELECT start_date, end_date FROM terms WHERE id = ?', [$slot['term_id']]);
        if ($term === null) {
            return [];
        }
        $from = max(date('Y-m-d'), $term['start_date']);
        $d = new DateTimeImmutable($from);
        $d = $d->modify('+' . (((int) $slot['day_of_week'] - (int) $d->format('N') + 7) % 7) . ' days');
        $dates = [];
        for ($end = new DateTimeImmutable($term['end_date']); $d <= $end; $d = $d->modify('+7 days')) {
            $dates[] = $d->format('Y-m-d');
        }
        return $dates;
    }

    private static function hms(string $t): string
    {
        return strlen($t) === 5 ? "$t:00" : substr($t, 0, 8);
    }
}
