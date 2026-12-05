<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use DateTimeImmutable;
use LogicException;

/**
 * ScheduleBuilder — BUILDER PATTERN
 * -----------------------------------------------------------------
 * Problem:  a student's schedule is assembled from FOUR sources —
 *           enrollments -> meeting slots -> slot releases -> overwrites —
 *           and sometimes we want the general weekly pattern (no releases or
 *           overwrites), sometimes one concrete week (with them). One giant
 *           constructor or function with many flags would be hard to read.
 * Solution: build the product (a Schedule) step by step through small,
 *           chainable methods, then call build() to get the finished object.
 *
 *   $schedule = (new ScheduleBuilder())
 *       ->forStudent(7)
 *       ->forTerm(null)            // null = active term
 *       ->forWeekOf('2026-12-07')  // optional: a concrete week
 *       ->withEnrollments()
 *       ->withMeetingSlots()
 *       ->applyReleases()          // needs forWeekOf()
 *       ->applySlotChanges()       // moved / online that day
 *       ->applyOverwrites()        // room taken by someone else that day
 *       ->applyBlockedDates()      // holidays, class suspensions
 *       ->applyTimeStatus()        // DONE (gray) / ONGOING / NEXT / UPCOMING
 *       ->build();
 *
 * A teacher's timetable uses the same builder:
 *   ->forTeacher(4)->forTerm(null)->forWeekOf(...)->withTeachingOfferings()->withMeetingSlots()...
 *
 * ScheduleDirector holds the two common "recipes" so controllers don't
 * repeat the step order.
 */
final class ScheduleBuilder
{
    private Database $db;
    private ?array $student = null;   // the person: a student, or a teacher (see $kind)
    private string $kind = 'student'; // 'student' | 'faculty'
    private ?array $term = null;
    private ?DateTimeImmutable $weekStart = null;
    private ?array $enrollments = null;
    private array $entries = [];
    private bool $slotsLoaded = false;
    private array $warnings = [];

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function forStudent(int $studentId): self
    {
        $this->student = $this->db->fetch(
            'SELECT u.id, u.email, u.last_name, u.first_name, u.middle_name, u.suffix,
                    sp.student_id AS student_number, sp.year_level, sp.student_type
               FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id
              WHERE u.id = ?',
            [$studentId]
        ) ?? throw HttpException::notFound('Student');
        return $this;
    }

    /** A teacher's timetable: their claimed offerings instead of enrollments. */
    public function forTeacher(int $teacherId): self
    {
        $this->student = $this->db->fetch(
            'SELECT id, email, last_name, first_name, middle_name, suffix FROM users WHERE id = ?',
            [$teacherId]
        ) ?? throw HttpException::notFound('Faculty member');
        $this->kind = 'faculty';
        return $this;
    }

    /** null = the currently active term. */
    public function forTerm(?int $termId): self
    {
        $this->term = $termId === null
            ? $this->db->fetch('SELECT * FROM terms WHERE is_active = 1')
            : $this->db->fetch('SELECT * FROM terms WHERE id = ?', [$termId]);
        if ($this->term === null) {
            throw HttpException::notFound($termId === null ? 'Active term' : 'Term');
        }
        return $this;
    }

    /** Any date; the schedule covers Monday-Sunday of that week. */
    public function forWeekOf(string $date): self
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date)
            ?: throw new HttpException(422, 'week_of must be a date in YYYY-MM-DD format.');
        $this->weekStart = $day->modify('-' . ((int) $day->format('N') - 1) . ' days'); // back to Monday
        return $this;
    }

    /** Step 1: which offerings is the student actively enrolled in this term? */
    public function withEnrollments(): self
    {
        $this->requireStudentAndTerm();
        $this->enrollments = $this->db->fetchAll(
            "SELECT e.id AS enrollment_id, o.id AS offering_id, s.code AS section_code,
                    sub.code AS subject_code, sub.title AS subject_title, sub.units,
                    t.last_name AS teacher_last, t.first_name AS teacher_first,
                    t.middle_name AS teacher_middle, t.suffix AS teacher_suffix
               FROM enrollments e
               JOIN offerings o ON o.id = e.offering_id
               JOIN sections s ON s.id = o.section_id
               JOIN subjects sub ON sub.id = o.subject_id
               LEFT JOIN users t ON t.id = o.teacher_id
              WHERE e.student_id = ? AND e.status = 'ACTIVE' AND s.term_id = ?
              ORDER BY sub.code",
            [$this->student['id'], $this->term['id']]
        );
        return $this;
    }

    /** Step 1 (teacher version): the offerings this teacher claimed this term, with student counts. */
    public function withTeachingOfferings(): self
    {
        $this->requireStudentAndTerm();
        $this->enrollments = $this->db->fetchAll(
            "SELECT NULL AS enrollment_id, o.id AS offering_id, s.code AS section_code,
                    sub.code AS subject_code, sub.title AS subject_title, sub.units,
                    t.last_name AS teacher_last, t.first_name AS teacher_first,
                    t.middle_name AS teacher_middle, t.suffix AS teacher_suffix,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.offering_id = o.id AND e.status = 'ACTIVE') AS enrolled_count
               FROM offerings o
               JOIN sections s ON s.id = o.section_id
               JOIN subjects sub ON sub.id = o.subject_id
               JOIN users t ON t.id = o.teacher_id
              WHERE o.teacher_id = ? AND s.term_id = ?
              ORDER BY sub.code, s.code",
            [$this->student['id'], $this->term['id']]
        );
        return $this;
    }

    /** Step 2: expand each offering into its weekly meeting slots. */
    public function withMeetingSlots(): self
    {
        if ($this->enrollments === null) {
            throw new LogicException('Call withEnrollments() before withMeetingSlots().');
        }
        $byOffering = array_column($this->enrollments, null, 'offering_id');
        if ($byOffering === []) {
            $this->slotsLoaded = true;
            return $this;
        }

        $in = implode(',', array_fill(0, count($byOffering), '?'));
        $slots = $this->db->fetchAll(
            "SELECT ms.*, r.code AS room_code, r.name AS room_name
               FROM meeting_slots ms LEFT JOIN rooms r ON r.id = ms.room_id
              WHERE ms.offering_id IN ($in)
              ORDER BY ms.day_of_week, ms.start_time",
            array_keys($byOffering)
        );

        foreach ($slots as $slot) {
            $e = $byOffering[$slot['offering_id']];
            $this->entries[(int) $slot['id']] = [
                'meeting_slot_id' => (int) $slot['id'],
                'offering_id'     => (int) $slot['offering_id'],
                'subject_code'    => $e['subject_code'],
                'subject_title'   => $e['subject_title'],
                'units'           => (float) $e['units'],
                'section_code'    => $e['section_code'],
                'teacher'         => $e['teacher_last'] === null ? null : NameFormatter::firstLast([
                    'first_name' => $e['teacher_first'], 'middle_name' => $e['teacher_middle'],
                    'last_name'  => $e['teacher_last'], 'suffix' => $e['teacher_suffix'],
                ]),
                'slot_type'       => $slot['slot_type'],
                'day_of_week'     => (int) $slot['day_of_week'],
                'day_name'        => self::dayName((int) $slot['day_of_week']),
                'date'            => $this->weekStart?->modify('+' . ($slot['day_of_week'] - 1) . ' days')->format('Y-m-d'),
                'start_time'      => substr($slot['start_time'], 0, 5),
                'end_time'        => substr($slot['end_time'], 0, 5),
                'room'            => $slot['room_id'] === null ? null : ['id' => (int) $slot['room_id'], 'code' => $slot['room_code'], 'name' => $slot['room_name']],
                'status'          => 'SCHEDULED',
                'note'            => null,
                'meet_link'       => null,
                'original'        => null,
                'overwrite'       => null,
                'time_status'     => null,
                'room_other'      => null,   // MOVED to a place outside the room list ("Others…")
                'from_attendance' => false,  // MOVED because attendance was taken in another room
            ];
        }
        $this->slotsLoaded = true;
        return $this;
    }

    /** Step 3 (week view only): occurrences the teacher released -> no class that day. */
    public function applyReleases(): self
    {
        foreach ($this->weekRows('slot_releases', 'release_date') as $r) {
            $entry = &$this->entries[(int) $r['meeting_slot_id']];
            if ($entry['date'] === $r['release_date']) {
                $entry['status'] = 'RELEASED';
                // Never the teacher's reason: release is anonymous to students (CLAUDE.md §4.7).
                $entry['note'] = "There's no class in this hour.";
                // Turned back on while the room was held: the class waits in the queue.
                if ($this->db->fetchValue(
                    "SELECT 1 FROM reservation_queue WHERE meeting_slot_id = ? AND queue_date = ? AND status = 'WAITING'",
                    [$r['meeting_slot_id'], $r['release_date']]
                )) {
                    $entry['status'] = 'WAITING_ROOM';
                    $entry['note'] = 'Waiting for the room (in the queue). It shows here as soon as the room frees up.';
                }
            }
            unset($entry);
        }
        return $this;
    }

    /**
     * Step 4 (week view only): one-date changes made by the teacher (slot_changes):
     *   MOVED  -> another room and/or time that day ("Room changed from X to Y")
     *   ONLINE -> online class with a Google Meet link; no room
     */
    public function applySlotChanges(): self
    {
        $rooms = [];
        foreach ($this->weekRows('slot_changes', 'change_date') as $c) {
            $entry = &$this->entries[(int) $c['meeting_slot_id']];
            if ($entry['date'] !== $c['change_date'] || $entry['status'] === 'RELEASED') {
                unset($entry);
                continue;
            }
            $entry['original'] = ['room' => $entry['room'], 'start_time' => $entry['start_time'], 'end_time' => $entry['end_time']];
            if ($c['change_type'] === 'ONLINE') {
                $entry['status'] = 'ONLINE';
                $entry['room'] = null;
                $entry['meet_link'] = $c['meet_link'];
                $entry['note'] = 'Online class';
                unset($entry);
                continue;
            }
            if ($c['new_room_id'] !== null) {
                $roomId = (int) $c['new_room_id'];
                $rooms[$roomId] ??= $this->db->fetch('SELECT id, code, name FROM rooms WHERE id = ?', [$roomId]);
                $entry['room'] = $rooms[$roomId] ? ['id' => $roomId, 'code' => $rooms[$roomId]['code'], 'name' => $rooms[$roomId]['name']] : null;
            } elseif ($c['new_room_other'] !== null) {
                $entry['room'] = null;
                $entry['room_other'] = $c['new_room_other'];
            }
            $entry['from_attendance'] = $c['attendance_session_id'] !== null;
            if ($c['new_start_time'] !== null) {
                $entry['start_time'] = substr($c['new_start_time'], 0, 5);
            }
            if ($c['new_end_time'] !== null) {
                $entry['end_time'] = substr($c['new_end_time'], 0, 5);
            }
            $entry['status'] = 'MOVED';
            $entry['note'] = $c['reason'];
            unset($entry);
        }
        return $this;
    }

    /**
     * Step 5 (week view only): someone OVERWROTE the class's room that date
     * (CLAUDE.md §4.9). Shows "Overwritten · Scheduled · (name)"; the class's
     * teacher stays visible as Reserved.
     */
    public function applyOverwrites(): self
    {
        if ($this->weekStart === null) {
            throw new LogicException('applyOverwrites() needs forWeekOf() first.');
        }
        $byDate = [];
        foreach ($this->entries as $id => $entry) {
            $byDate[$entry['date']][] = $id;
        }
        foreach ($byDate as $date => $ids) {
            foreach (OccupancyService::classOverwritesOn($date, $ids) as $slotId => $o) {
                $entry = &$this->entries[$slotId];
                // Only while the class is still in the room that was overwritten.
                if (in_array($entry['status'], OccupancyService::USES_ROOM, true) && $o['room_id'] === ($entry['room']['id'] ?? null)) {
                    $entry['status'] = 'OVERWRITTEN';
                    $entry['overwrite'] = $o;
                    $entry['note'] = 'Overwritten · Scheduled · ' . $o['scheduled']['name'];
                }
                unset($entry);
            }
        }
        return $this;
    }

    /** Step 6 (week view only): holidays and class suspensions (blocked_dates). */
    public function applyBlockedDates(): self
    {
        if ($this->weekStart === null) {
            throw new LogicException('applyBlockedDates() needs forWeekOf() first.');
        }
        $cache = [];
        foreach ($this->entries as &$entry) {
            $cache[$entry['date']] ??= OccupancyService::blocksOn($entry['date']);
            $block = OccupancyService::blockFor($cache[$entry['date']], $entry['room']['id'] ?? null, $entry['end_time']);
            if ($block !== null) {
                $entry['status'] = $block['type'] === 'SUSPENSION' ? 'SUSPENDED' : 'HOLIDAY';
                $entry['note'] = $block['name'];
                $entry['meet_link'] = null;
            }
        }
        unset($entry);
        return $this;
    }

    /**
     * Step 7 (week view only): where each class stands compared with NOW
     * (instructor's request, Dec 2026): DONE (shown gray) / ONGOING / NEXT (the
     * next class today that is not gray) / UPCOMING. Classes not held
     * (released, holiday...) are still marked by time so the page can gray them.
     */
    public function applyTimeStatus(?DateTimeImmutable $now = null): self
    {
        if ($this->weekStart === null) {
            throw new LogicException('applyTimeStatus() needs forWeekOf() first.');
        }
        $now ??= new DateTimeImmutable('now');
        $today = $now->format('Y-m-d');
        $nowTime = $now->format('H:i');
        $nextId = null;
        $nextStart = null;

        foreach ($this->entries as $id => &$entry) {
            if ($entry['date'] < $today || ($entry['date'] === $today && $entry['end_time'] <= $nowTime)) {
                $entry['time_status'] = 'DONE';
            } elseif ($entry['date'] === $today && $entry['start_time'] <= $nowTime) {
                $entry['time_status'] = 'ONGOING';
            } else {
                $entry['time_status'] = 'UPCOMING';
                $held = in_array($entry['status'], OccupancyService::IS_HELD, true) || $entry['status'] === 'OVERWRITTEN';
                $key = $entry['date'] . ' ' . $entry['start_time'];
                if ($held && ($nextStart === null || $key < $nextStart)) {
                    $nextStart = $key;
                    $nextId = $id;
                }
            }
        }
        unset($entry);
        if ($nextId !== null) {
            $this->entries[$nextId]['time_status'] = 'NEXT';
        }
        return $this;
    }

    /** Final step: validate that the required parts exist and return the product. */
    public function build(): Schedule
    {
        $this->requireStudentAndTerm();
        if (!$this->slotsLoaded) {
            throw new LogicException('Call withEnrollments() and withMeetingSlots() before build().');
        }

        $week = null;
        if ($this->weekStart !== null) {
            $weekEnd = $this->weekStart->modify('+6 days');
            $week = ['start' => $this->weekStart->format('Y-m-d'), 'end' => $weekEnd->format('Y-m-d')];
            if ($weekEnd->format('Y-m-d') < $this->term['start_date'] || $week['start'] > $this->term['end_date']) {
                $this->warnings[] = 'The selected week is outside the term dates.';
            }
        }

        return new Schedule(
            kind: $this->kind,
            student: $this->student,
            term: $this->term,
            week: $week,
            entries: array_values($this->entries),
            offerings: $this->enrollments ?? [],
            warnings: $this->warnings,
        );
    }

    // ------------------------------------------------------------------

    private function requireStudentAndTerm(): void
    {
        if ($this->student === null || $this->term === null) {
            throw new LogicException('Call forStudent() or forTeacher(), and forTerm() first.');
        }
    }

    /** Rows of a BE-2 table (slot_releases / overwrites) for this week's slots. */
    private function weekRows(string $table, string $dateColumn): array
    {
        if ($this->weekStart === null) {
            throw new LogicException('applyReleases()/applySlotChanges() need forWeekOf() first.');
        }
        if ($this->entries === []) {
            return [];
        }
        $ids = array_keys($this->entries);
        $in = implode(',', array_fill(0, count($ids), '?'));
        // $table and $dateColumn are fixed strings from this class, never user input.
        // Only slot_releases and slot_changes are read here.
        return $this->db->fetchAll(
            "SELECT * FROM `$table` WHERE meeting_slot_id IN ($in) AND `$dateColumn` BETWEEN ? AND ?",
            [...$ids, $this->weekStart->format('Y-m-d'), $this->weekStart->modify('+6 days')->format('Y-m-d')]
        );
    }

    public static function dayName(int $day): string
    {
        return ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$day] ?? '?';
    }
}
