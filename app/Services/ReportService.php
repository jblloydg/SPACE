<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use DateTimeImmutable;

/**
 * Dashboards and reports (instructor's must-haves from the Dec 3 defense +
 * CLAUDE.md §6 item 12). Program Head and admin see everything; a teacher
 * sees only their own teaching load.
 *
 * Every report returns plain rows plus a "charts" block that Chart.js can use
 * directly: {labels: [...], series: [{name, values: [...]}]}.
 *
 * Release visibility (decision Dec 5): these reports show which subject /
 * teacher has no class or is online — they are for the Program Head and admin
 * only. Students never reach them.
 */
final class ReportService
{
    private const HELD = ['SCHEDULED', 'MOVED', 'ONLINE', 'OVERWRITTEN'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /**
     * One day: every class with its status (held / moved / online / no class /
     * holiday / overwritten), its time status (done = gray, ongoing, next,
     * upcoming), the enrolled count, whether attendance was taken and the room
     * really used. Plus one line per teacher ("who is teaching today").
     */
    public static function daily(string $date, array $filter = []): array
    {
        $classes = OccupancyService::classesOn($date, array_intersect_key($filter, array_flip(['teacher_id', 'section_id'])));
        $enrolled = self::enrolledCounts(array_column($classes, 'offering_id'));
        $sessions = self::sessionsOn($date);
        $now = new DateTimeImmutable('now');
        $today = $now->format('Y-m-d');
        $nowTime = $now->format('H:i');

        $rows = [];
        $nextKey = null;
        foreach ($classes as $c) {
            if (!empty($filter['status']) && $c['status'] !== $filter['status']) {
                continue;
            }
            $session = $sessions[$c['offering_id']] ?? null;
            $timeStatus = $date < $today || ($date === $today && $c['end_time'] <= $nowTime) ? 'DONE'
                : ($date === $today && $c['start_time'] <= $nowTime ? 'ONGOING' : 'UPCOMING');
            $rows[] = [
                'meeting_slot_id'  => $c['meeting_slot_id'],
                'offering_id'      => $c['offering_id'],
                'subject_code'     => $c['subject_code'],
                'subject_title'    => $c['subject_title'],
                'section_code'     => $c['section_code'],
                'slot_type'        => $c['slot_type'],
                'teacher'          => $c['teacher_id'] === null ? null : ['id' => $c['teacher_id'], 'name' => $c['teacher_name']],
                'start_time'       => $c['start_time'],
                'end_time'         => $c['end_time'],
                'room'             => $c['room'] ?? ($c['original']['room'] ?? null),
                'status'           => $c['status'],
                'status_label'     => self::statusLabel($c['status']),
                'time_status'      => $timeStatus,
                'meet_link'        => $c['meet_link'],
                'note'             => $c['note'],
                'released_by'      => $c['released_by'],
                'overwrite'        => $c['overwrite'],
                'enrolled_count'   => $enrolled[$c['offering_id']] ?? 0,
                'attendance_taken' => $session !== null,
                'room_used'        => $session === null ? null : ($session['room_id'] === null ? 'Others' : $session['room_code']),
            ];
        }
        usort($rows, static fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
        foreach ($rows as $i => $r) {
            if ($r['time_status'] === 'UPCOMING' && in_array($r['status'], self::HELD, true)) {
                $rows[$i]['time_status'] = 'NEXT';
                break;
            }
        }

        // Who is teaching today (one line per teacher).
        $faculty = [];
        foreach ($rows as $r) {
            if ($r['teacher'] === null) {
                continue;
            }
            $id = $r['teacher']['id'];
            $faculty[$id] ??= ['teacher' => $r['teacher'], 'classes' => 0, 'held' => 0, 'online' => 0, 'no_class' => 0, 'subjects' => []];
            $faculty[$id]['classes']++;
            $faculty[$id][$r['status'] === 'ONLINE' ? 'online' : (in_array($r['status'], self::HELD, true) ? 'held' : 'no_class')]++;
            $faculty[$id]['subjects'][] = "{$r['subject_code']} {$r['section_code']} ({$r['status_label']})";
        }
        foreach ($faculty as &$f) {
            $f['status'] = $f['held'] > 0 ? 'TEACHING' : ($f['online'] > 0 ? 'ONLINE_ONLY' : 'NO_CLASS');
        }
        unset($f);

        $totals = array_count_values(array_column($rows, 'status'));
        return [
            'date'    => $date,
            'blocked' => OccupancyService::blocksOn($date),
            'totals'  => [
                'classes'  => count($rows),
                'held'     => ($totals['SCHEDULED'] ?? 0) + ($totals['MOVED'] ?? 0) + ($totals['OVERWRITTEN'] ?? 0),
                'online'   => $totals['ONLINE'] ?? 0,
                'no_class' => ($totals['RELEASED'] ?? 0) + ($totals['HOLIDAY'] ?? 0) + ($totals['SUSPENDED'] ?? 0),
                'waiting_room' => $totals['WAITING_ROOM'] ?? 0,
            ],
            'classes' => $rows,
            'faculty' => array_values($faculty),
            'charts'  => [
                'status' => ['labels' => array_map([self::class, 'statusLabel'], array_keys($totals)), 'series' => [['name' => 'Classes', 'values' => array_values($totals)]]],
            ],
        ];
    }

    /**
     * A month (e.g. 2026-12): who teaches on which day. One row per teacher
     * with the classes held / online / no class for every day, plus day totals
     * for a stacked chart.
     */
    public static function facultyActivity(string $month): array
    {
        $first = DateTimeImmutable::createFromFormat('!Y-m', $month) ?: throw new HttpException(422, 'month must be YYYY-MM.', ['month' => ['Use YYYY-MM.']]);
        $days = (int) $first->format('t');
        $labels = [];
        $held = $online = $noClass = [];
        $teachers = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $first->modify("+$i days");
            $date = $d->format('Y-m-d');
            $labels[] = $d->format('M j');
            $count = ['held' => 0, 'online' => 0, 'no_class' => 0];
            foreach (OccupancyService::classesOn($date) as $c) {
                $kind = $c['status'] === 'ONLINE' ? 'online' : (in_array($c['status'], self::HELD, true) ? 'held' : 'no_class');
                $count[$kind]++;
                if ($c['teacher_id'] === null) {
                    continue;
                }
                $t = &$teachers[$c['teacher_id']];
                $t ??= ['teacher' => ['id' => $c['teacher_id'], 'name' => $c['teacher_name']], 'days' => [], 'days_teaching' => 0, 'held' => 0, 'online' => 0, 'no_class' => 0];
                $t['days'][$date] ??= ['held' => 0, 'online' => 0, 'no_class' => 0];
                $t['days'][$date][$kind]++;
                $t[$kind]++;
                unset($t);
            }
            $held[] = $count['held'];
            $online[] = $count['online'];
            $noClass[] = $count['no_class'];
        }
        foreach ($teachers as &$t) {
            $t['days_teaching'] = count(array_filter($t['days'], static fn ($d) => $d['held'] + $d['online'] > 0));
        }
        unset($t);
        usort($teachers, static fn ($a, $b) => strcmp($a['teacher']['name'], $b['teacher']['name']));

        return [
            'month'   => $first->format('Y-m'),
            'faculty' => array_values($teachers),
            'charts'  => [
                'per_day' => ['labels' => $labels, 'series' => [
                    ['name' => 'Held', 'values' => $held],
                    ['name' => 'Online', 'values' => $online],
                    ['name' => 'No class', 'values' => $noClass],
                ]],
                'days_teaching' => [
                    'labels' => array_map(static fn ($t) => $t['teacher']['name'], array_values($teachers)),
                    'series' => [['name' => 'Days teaching', 'values' => array_map(static fn ($t) => $t['days_teaching'], array_values($teachers))]],
                ],
            ],
        ];
    }

    /**
     * Teaching load: each teacher -> their subjects (offerings) with the
     * enrolled student count. $teacherId limits it to one teacher.
     */
    public static function teachingLoad(?int $termId, ?int $teacherId = null): array
    {
        $termId ??= (int) (self::db()->fetchValue('SELECT id FROM terms WHERE is_active = 1') ?: 0);
        $params = [$termId];
        $sql = "SELECT o.id AS offering_id, o.teacher_id, s.code AS section_code, sub.code AS subject_code, sub.title AS subject_title,
                       sub.units, sub.subject_type, u.first_name, u.middle_name, u.last_name, u.suffix,
                       (SELECT COUNT(*) FROM enrollments e WHERE e.offering_id = o.id AND e.status = 'ACTIVE') AS enrolled_count,
                       (SELECT COUNT(*) FROM attendance_sessions a WHERE a.offering_id = o.id) AS sessions_taken
                  FROM offerings o
                  JOIN sections s ON s.id = o.section_id
                  JOIN subjects sub ON sub.id = o.subject_id
                  JOIN users u ON u.id = o.teacher_id
                 WHERE s.term_id = ?";
        if ($teacherId !== null) {
            $sql .= ' AND o.teacher_id = ?';
            $params[] = $teacherId;
        }
        $rows = self::db()->fetchAll($sql . ' ORDER BY u.last_name, u.first_name, sub.code, s.code', $params);

        $faculty = [];
        foreach ($rows as $r) {
            $id = (int) $r['teacher_id'];
            $faculty[$id] ??= ['teacher' => ['id' => $id, 'name' => NameFormatter::firstLast($r)], 'subjects' => [], 'subject_count' => 0, 'student_count' => 0, 'units' => 0.0];
            $faculty[$id]['subjects'][] = [
                'offering_id'    => (int) $r['offering_id'],
                'subject_code'   => $r['subject_code'],
                'subject_title'  => $r['subject_title'],
                'subject_type'   => $r['subject_type'],
                'section_code'   => $r['section_code'],
                'units'          => (float) $r['units'],
                'enrolled_count' => (int) $r['enrolled_count'],
                'sessions_taken' => (int) $r['sessions_taken'],
            ];
            $faculty[$id]['subject_count']++;
            $faculty[$id]['student_count'] += (int) $r['enrolled_count'];
            $faculty[$id]['units'] += (float) $r['units'];
        }
        $faculty = array_values($faculty);
        return [
            'term_id' => $termId,
            'faculty' => $faculty,
            'charts'  => [
                'students_per_faculty' => [
                    'labels' => array_map(static fn ($f) => $f['teacher']['name'], $faculty),
                    'series' => [['name' => 'Students', 'values' => array_column($faculty, 'student_count')], ['name' => 'Subjects', 'values' => array_column($faculty, 'subject_count')]],
                ],
                'students_per_subject' => [
                    'labels' => array_map(static fn ($r) => "{$r['subject_code']} {$r['section_code']}", $rows),
                    'series' => [['name' => 'Enrolled', 'values' => array_map(static fn ($r) => (int) $r['enrolled_count'], $rows)]],
                ],
            ],
        ];
    }

    /**
     * Room usage between two dates: scheduled class hours vs the rooms really
     * used (attendance "room used"), booked hours by type, "Others" (counted
     * as one group, never by the typed name), and peak hours.
     */
    public static function roomUsage(string $from, string $to): array
    {
        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        if ($end < $start || $start->diff($end)->days > 92) {
            throw new HttpException(422, 'Pick a range of at most 92 days.', ['date_to' => ['Pick a range of at most 92 days.']]);
        }
        $rooms = self::db()->fetchAll('SELECT id, room_no, code, name, room_type FROM rooms WHERE deleted_at IS NULL ORDER BY code');
        $usage = [];
        foreach ($rooms as $r) {
            $usage[(int) $r['id']] = ['room' => $r, 'scheduled_hours' => 0.0, 'used_sessions' => 0, 'used_hours' => 0.0, 'booked_hours' => 0.0, 'mismatches' => 0];
        }
        $peak = array_fill_keys(range(7, 21), 0);

        // Scheduled classes that use a room.
        for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
            foreach (OccupancyService::classesOn($d->format('Y-m-d')) as $c) {
                if (in_array($c['status'], OccupancyService::USES_ROOM, true) && isset($usage[$c['room']['id']])) {
                    $usage[$c['room']['id']]['scheduled_hours'] += self::hours($c['start_time'], $c['end_time']);
                    for ($h = (int) substr($c['start_time'], 0, 2); $h < (int) ceil(TimeGrid::toMinutes($c['end_time']) / 60); $h++) {
                        if (isset($peak[$h])) {
                            $peak[$h]++;
                        }
                    }
                }
            }
        }
        // Rooms really used (attendance) — and "Others" as one group.
        $sessions = self::db()->fetchAll(
            "SELECT a.room_id, a.room_other, a.start_time, a.end_time, ms.room_id AS scheduled_room_id
               FROM attendance_sessions a LEFT JOIN meeting_slots ms ON ms.id = a.meeting_slot_id
              WHERE a.session_date BETWEEN ? AND ?",
            [$from, $to]
        );
        $others = 0;
        foreach ($sessions as $s) {
            if ($s['room_id'] === null) {
                $others++;
                continue;
            }
            $u = &$usage[(int) $s['room_id']];
            if (isset($u)) {
                $u['used_sessions']++;
                $u['used_hours'] += self::hours($s['start_time'], (string) ($s['end_time'] ?? $s['start_time']));
                if ($s['scheduled_room_id'] !== null && (int) $s['scheduled_room_id'] !== (int) $s['room_id']) {
                    $u['mismatches']++;
                }
            }
            unset($u);
        }
        // Booked hours (approved or completed bookings) and bookings per type.
        $bookings = self::db()->fetchAll(
            "SELECT room_id, type, start_time, end_time FROM reservations
              WHERE reservation_date BETWEEN ? AND ? AND status IN ('APPROVED','COMPLETED')",
            [$from, $to]
        );
        $perType = [];
        foreach ($bookings as $b) {
            if (isset($usage[(int) $b['room_id']])) {
                $usage[(int) $b['room_id']]['booked_hours'] += self::hours($b['start_time'], $b['end_time']);
            }
            $perType[$b['type']] = ($perType[$b['type']] ?? 0) + 1;
        }

        $rows = array_values($usage);
        foreach ($rows as &$r) {
            foreach (['scheduled_hours', 'used_hours', 'booked_hours'] as $k) {
                $r[$k] = round($r[$k], 2);
            }
        }
        unset($r);
        return [
            'from'           => $from,
            'to'             => $to,
            'rooms'          => $rows,
            'others_sessions'=> $others,
            'charts'         => [
                'room_hours' => [
                    'labels' => array_map(static fn ($r) => $r['room']['code'], $rows),
                    'series' => [
                        ['name' => 'Scheduled', 'values' => array_column($rows, 'scheduled_hours')],
                        ['name' => 'Used (attendance)', 'values' => array_column($rows, 'used_hours')],
                        ['name' => 'Booked', 'values' => array_column($rows, 'booked_hours')],
                    ],
                ],
                'room_used_incl_others' => [
                    'labels' => [...array_map(static fn ($r) => $r['room']['code'], $rows), 'Others'],
                    'series' => [['name' => 'Sessions', 'values' => [...array_column($rows, 'used_sessions'), $others]]],
                ],
                'bookings_per_type' => ['labels' => array_keys($perType), 'series' => [['name' => 'Bookings', 'values' => array_values($perType)]]],
                'peak_hours' => [
                    'labels' => array_map(static fn ($h) => TimeGrid::fromMinutes($h * 60), array_keys($peak)),
                    'series' => [['name' => 'Classes in rooms', 'values' => array_values($peak)]],
                ],
            ],
        ];
    }

    /** Admin / Program Head dashboard tiles + small charts. */
    public static function summary(): array
    {
        $db = self::db();
        $today = date('Y-m-d');
        $monday = ReservationService::monday($today);
        $sunday = (new DateTimeImmutable($monday))->modify('+6 days')->format('Y-m-d');
        $roles = $db->fetchAll('SELECT r.code, COUNT(*) AS n FROM user_roles ur JOIN roles r ON r.id = ur.role_id JOIN users u ON u.id = ur.user_id WHERE u.status = \'ACTIVE\' GROUP BY r.code ORDER BY r.id');
        $daily = self::daily($today);
        return [
            'date'  => $today,
            'tiles' => [
                'classes_today'         => $daily['totals']['classes'],
                'held_today'            => $daily['totals']['held'],
                'online_today'          => $daily['totals']['online'],
                'no_class_today'        => $daily['totals']['no_class'],
                'faculty_teaching_today'=> count(array_filter($daily['faculty'], static fn ($f) => $f['status'] !== 'NO_CLASS')),
                'pending_approvals'     => (int) $db->fetchValue("SELECT COUNT(*) FROM reservations WHERE status = 'PENDING' AND on_overwrite_id IS NULL"),
                'bookings_this_week'    => (int) $db->fetchValue("SELECT COUNT(*) FROM reservations WHERE reservation_date BETWEEN ? AND ? AND status IN ('APPROVED','COMPLETED','PENDING')", [$monday, $sunday]),
                'releases_this_week'    => (int) $db->fetchValue('SELECT COUNT(*) FROM slot_releases WHERE release_date BETWEEN ? AND ?', [$monday, $sunday]),
                'active_overwrites'     => (int) $db->fetchValue("SELECT COUNT(*) FROM overwrites WHERE status = 'ACTIVE'"),
                'open_petitions'        => (int) $db->fetchValue("SELECT COUNT(*) FROM petitions WHERE status IN ('OPEN','THRESHOLD_REACHED')"),
                'pending_join_requests' => (int) $db->fetchValue("SELECT COUNT(*) FROM join_requests WHERE status = 'PENDING'"),
                'rooms'                 => (int) $db->fetchValue('SELECT COUNT(*) FROM rooms WHERE deleted_at IS NULL AND is_active = 1'),
            ],
            'charts' => [
                'users_by_role' => ['labels' => array_column($roles, 'code'), 'series' => [['name' => 'Users', 'values' => array_map('intval', array_column($roles, 'n'))]]],
                'today_status'  => $daily['charts']['status'],
            ],
        ];
    }

    // ------------------------------------------------------------------

    public static function statusLabel(string $status): string
    {
        return [
            'SCHEDULED' => 'Holding class', 'MOVED' => 'Moved', 'ONLINE' => 'Online class', 'RELEASED' => 'No class',
            'HOLIDAY' => 'Holiday', 'SUSPENDED' => 'Suspended', 'OVERWRITTEN' => 'Room overwritten',
            'WAITING_ROOM' => 'Waiting for the room (queue)',
        ][$status] ?? $status;
    }

    private static function enrolledCounts(array $offeringIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $offeringIds)));
        if ($ids === []) {
            return [];
        }
        $rows = self::db()->fetchAll(
            "SELECT offering_id, COUNT(*) AS n FROM enrollments WHERE status = 'ACTIVE' AND offering_id IN (" . implode(',', $ids) . ') GROUP BY offering_id'
        );
        return array_map('intval', array_column($rows, 'n', 'offering_id'));
    }

    /** Attendance sessions of a date, keyed by offering (with the room used). */
    private static function sessionsOn(string $date): array
    {
        $rows = self::db()->fetchAll(
            'SELECT a.offering_id, a.room_id, a.room_other, r.code AS room_code FROM attendance_sessions a LEFT JOIN rooms r ON r.id = a.room_id WHERE a.session_date = ?',
            [$date]
        );
        return array_column($rows, null, 'offering_id');
    }

    private static function hours(string $start, string $end): float
    {
        return max(0, TimeGrid::toMinutes($end) - TimeGrid::toMinutes($start)) / 60;
    }
}
