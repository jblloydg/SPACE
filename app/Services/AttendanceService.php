<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Offering;

/**
 * Attendance is taken ONLY by the offering's assigned teacher.
 * A session is one class meeting; creating it pre-fills one record per
 * actively enrolled student (default PRESENT, so the teacher only marks
 * the exceptions). Closing a session locks its records.
 *
 * Leader's decisions (Dec 5, 2026):
 *  - ROOM USED is required: room_id (pre-filled from the schedule by
 *    roomSuggestion()) or room_other ("Others…" typed text, counted as
 *    "Others" in reports). If that room belonged to someone else at that time,
 *    an automatic overwrite is recorded (OverwriteService::fromAttendance).
 *    Changing the room later undoes and redoes those overwrites.
 *  - Round 2: when the room used is NOT where the class is scheduled that day,
 *    the class is recorded as MOVED to the room used for that date
 *    (slot_changes linked to the session): the old room is freed (queue
 *    promoted), students see MOVED, and the room used shows the class.
 *    Changing the room used or deleting the session takes that back.
 *  - QR attendance (account QR): the teacher scans; the section's mayor can
 *    scan only after the teacher turns on QR mode TEACHER_MAYOR, and the mayor
 *    never sees the attendance list (scan() returns only the scanned name).
 */
final class AttendanceService
{
    public const STATUSES = ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED'];

    public static function assertTeacher(User $user, array $offeringOrSession): void
    {
        if (!$user->can('attendance.take') || !Scope::isTeacherOf($user, $offeringOrSession)) {
            throw HttpException::forbidden('Only the assigned teacher of this offering can take attendance.');
        }
    }

    public static function canView(User $user, array $session): bool
    {
        return $user->can('attendance.view_any')
            || Scope::isTeacherOf($user, $session)
            || Scope::isAdviserOf($user, $session);
    }

    public static function createSession(User $user, array $data): array
    {
        $offering = Offering::findOrFail((int) $data['offering_id'], 'Offering');
        self::assertTeacher($user, $offering);

        if (!empty($data['meeting_slot_id'])) {
            $belongs = Database::getInstance()->fetchValue(
                'SELECT 1 FROM meeting_slots WHERE id = ? AND offering_id = ?',
                [$data['meeting_slot_id'], $offering['id']]
            );
            if (!$belongs) {
                throw new ValidationException(['meeting_slot_id' => ['That meeting slot is not part of this offering.']]);
            }
        }
        $data['meeting_slot_id'] ??= self::guessMeetingSlot((int) $offering['id'], $data['session_date'], $data['start_time']);
        $default = $data['default_status'] ?? 'PRESENT';
        [$roomId, $roomOther] = self::resolveRoomUsed($data);
        $end = self::endTimeFor($data);
        TimeGrid::assertRange($data['start_time'], $end);

        return Database::getInstance()->transaction(function (Database $db) use ($user, $data, $offering, $default, $roomId, $roomOther, $end) {
            if ($roomId !== null) {
                $db->fetch('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$roomId]); // serialize with bookings
            }
            $sessionId = AttendanceSession::create([
                'offering_id'     => $offering['id'],
                'meeting_slot_id' => $data['meeting_slot_id'] ?? null,
                'room_id'         => $roomId,
                'room_other'      => $roomOther,
                'session_date'    => $data['session_date'],
                'start_time'      => $data['start_time'],
                'end_time'        => $end,
                'topic'           => $data['topic'] ?? null,
                'created_by'      => $user->id,
            ]);
            // One INSERT ... SELECT creates a record for every active student.
            $db->execute(
                "INSERT INTO attendance_records (session_id, student_id, status, marked_by)
                 SELECT ?, e.student_id, ?, ? FROM enrollments e
                  WHERE e.offering_id = ? AND e.status = 'ACTIVE'",
                [$sessionId, $default, $user->id, $offering['id']]
            );
            $session = AttendanceSession::find($sessionId);
            $session['class_moved'] = self::syncClassRoom($db, $session, $user);
            $session['auto_overwrites'] = $roomId === null ? []
                : OverwriteService::fromAttendance($session, $user->id, $roomId, $session['start_time'], $end);
            AuditLogger::log(AuditLogger::ATTENDANCE_ROOM, 'attendance_session', $sessionId, [
                'room_id' => $roomId, 'room_other' => $roomOther, 'auto_overwrites' => count($session['auto_overwrites']),
            ]);
            return $session;
        });
    }

    /**
     * The room to pre-fill on the attendance form: where that class is
     * scheduled on that date (the moved room if it was moved). Also returns
     * the active rooms for the picker; the page adds "Others…".
     */
    public static function roomSuggestion(User $user, int $offeringId, string $date, ?string $startTime): array
    {
        $offering = Offering::findOrFail($offeringId, 'Offering');
        self::assertTeacher($user, $offering);
        $occurrences = OccupancyService::classesOn($date, ['offering_ids' => [$offeringId]]);
        $pick = null;
        foreach ($occurrences as $o) {
            if ($pick === null || ($startTime !== null && abs(TimeGrid::toMinutes($o['start_time']) - TimeGrid::toMinutes($startTime)) < abs(TimeGrid::toMinutes($pick['start_time']) - TimeGrid::toMinutes($startTime)))) {
                $pick = $o;
            }
        }
        $suggested = $pick === null ? null : ($pick['room'] ?? ($pick['original']['room'] ?? null));
        return [
            'meeting_slot_id' => $pick['meeting_slot_id'] ?? null,
            'start_time'      => $pick['start_time'] ?? $startTime,
            'end_time'        => $pick['end_time'] ?? null,
            'class_status'    => $pick['status'] ?? null,
            'suggested_room'  => $suggested,
            'rooms'           => Database::getInstance()->fetchAll(
                'SELECT id, room_no, code, name, room_type FROM rooms WHERE is_active = 1 AND deleted_at IS NULL ORDER BY code'
            ),
            'others_label'    => 'Others…',
            'time_grid'       => ['step_minutes' => TimeGrid::STEP_MINUTES, 'from' => TimeGrid::dayStart(), 'to' => TimeGrid::dayEnd()],
        ];
    }

    /**
     * Keep the schedule in line with the room used (decision Dec 5, round 2).
     * Removes this session's previous automatic MOVED change, then, if the class
     * that day is somewhere else than the room used, records it as MOVED there.
     * The freed room goes to the queue. Returns the change made, or null.
     */
    private static function syncClassRoom(Database $db, array $session, User $user): ?array
    {
        $db->execute('DELETE FROM slot_changes WHERE attendance_session_id = ?', [$session['id']]);
        if (empty($session['meeting_slot_id'])) {
            return null; // an extra meeting: no class to move (OccupancyService counts the session itself)
        }
        $date = $session['session_date'];
        $occurrence = null;
        foreach (OccupancyService::classesOn($date, ['offering_ids' => [(int) $session['offering_id']]]) as $c) {
            if ($c['meeting_slot_id'] === (int) $session['meeting_slot_id']) {
                $occurrence = $c;
            }
        }
        if ($occurrence === null || in_array($occurrence['status'], ['RELEASED', 'WAITING_ROOM', 'HOLIDAY', 'SUSPENDED'], true)) {
            return null;
        }
        $usedRoomId = $session['room_id'] === null ? null : (int) $session['room_id'];
        $sameRoom = $usedRoomId !== null
            ? (int) ($occurrence['room']['id'] ?? 0) === $usedRoomId
            : ($occurrence['room'] === null && $occurrence['room_other'] === $session['room_other']);
        if ($sameRoom && $occurrence['status'] !== 'ONLINE') {
            return null;
        }
        $oldRoomId = $occurrence['room']['id'] ?? ($occurrence['original']['room']['id'] ?? null);
        $db->execute('DELETE FROM slot_changes WHERE meeting_slot_id = ? AND change_date = ?', [$session['meeting_slot_id'], $date]);
        $id = $db->insert(
            "INSERT INTO slot_changes (meeting_slot_id, change_date, change_type, new_room_id, new_room_other, reason, attendance_session_id, created_by)
             VALUES (?, ?, 'MOVED', ?, ?, 'Room used (attendance)', ?, ?)",
            [$session['meeting_slot_id'], $date, $usedRoomId, $usedRoomId === null ? $session['room_other'] : null, $session['id'], $user->id]
        );
        AuditLogger::log(AuditLogger::SLOT_CHANGE, 'slot_change', $id, ['meeting_slot_id' => (int) $session['meeting_slot_id'], 'date' => $date, 'type' => 'MOVED', 'from_attendance' => true]);
        if ($oldRoomId !== null && $oldRoomId !== $usedRoomId) {
            QueueService::promote((int) $oldRoomId, $date);
        }
        return $db->fetch('SELECT * FROM slot_changes WHERE id = ?', [$id]);
    }

    /** The class meeting of this offering on that date that overlaps the start time, if any. */
    private static function guessMeetingSlot(int $offeringId, string $date, string $start): ?int
    {
        foreach (OccupancyService::classesOn($date, ['offering_ids' => [$offeringId]]) as $c) {
            $from = TimeGrid::toMinutes($c['original']['start_time'] ?? $c['start_time']) - 30;
            $to = TimeGrid::toMinutes($c['original']['end_time'] ?? $c['end_time']);
            $at = TimeGrid::toMinutes(substr($start, 0, 5));
            if ($at >= $from && $at < $to) {
                return $c['meeting_slot_id'];
            }
        }
        return null;
    }

    /** Exactly one of room_id / room_other must be given (the room used is required). */
    private static function resolveRoomUsed(array $data): array
    {
        $roomId = isset($data['room_id']) && $data['room_id'] !== '' ? (int) $data['room_id'] : null;
        $other = isset($data['room_other']) ? trim((string) $data['room_other']) : '';
        if ($roomId === null && $other === '') {
            throw new ValidationException(['room_id' => ['Pick the room used for this class, or choose "Others…" and type it.']]);
        }
        if ($roomId !== null && $other !== '') {
            throw new ValidationException(['room_other' => ['Choose either a room or "Others…", not both.']]);
        }
        if ($roomId !== null && !Database::getInstance()->fetchValue('SELECT 1 FROM rooms WHERE id = ? AND deleted_at IS NULL', [$roomId])) {
            throw new ValidationException(['room_id' => ['Unknown room.']]);
        }
        return [$roomId, $roomId === null ? mb_substr($other, 0, 100) : null];
    }

    /** end_time as given, else the meeting slot's end, else one hour after the start. */
    private static function endTimeFor(array $data): string
    {
        if (!empty($data['end_time'])) {
            return substr((string) $data['end_time'], 0, 5);
        }
        if (!empty($data['meeting_slot_id'])) {
            $end = Database::getInstance()->fetchValue('SELECT end_time FROM meeting_slots WHERE id = ?', [$data['meeting_slot_id']]);
            if ($end) {
                return substr((string) $end, 0, 5);
            }
        }
        return TimeGrid::fromMinutes(min(TimeGrid::toMinutes((string) $data['start_time']) + 60, TimeGrid::toMinutes(TimeGrid::dayEnd())));
    }

    public static function updateSession(User $user, int $sessionId, array $data): array
    {
        $session = AttendanceSession::findOrFail($sessionId, 'Attendance session');
        self::assertTeacher($user, $session);
        $roomChanged = array_key_exists('room_id', $data) || array_key_exists('room_other', $data);

        return Database::getInstance()->transaction(function () use ($user, $session, $sessionId, $data, $roomChanged) {
            if ($roomChanged) {
                [$roomId, $roomOther] = self::resolveRoomUsed($data);
                OverwriteService::undoForSession($sessionId, $user); // old automatic overwrites go away
                $data['room_id'] = $roomId;
                $data['room_other'] = $roomOther;
            }
            if (isset($data['start_time']) || isset($data['end_time'])) {
                TimeGrid::assertRange($data['start_time'] ?? substr($session['start_time'], 0, 5), $data['end_time'] ?? substr((string) $session['end_time'], 0, 5));
            }
            AttendanceSession::update($sessionId, $data);
            $updated = AttendanceSession::find($sessionId);
            if ($roomChanged) {
                $updated['class_moved'] = self::syncClassRoom(Database::getInstance(), $updated, $user);
                $updated['auto_overwrites'] = $updated['room_id'] === null ? []
                    : OverwriteService::fromAttendance($updated, $user->id, (int) $updated['room_id'], $updated['start_time'], (string) $updated['end_time']);
                AuditLogger::log(AuditLogger::ATTENDANCE_ROOM, 'attendance_session', $sessionId, [
                    'room_id' => $updated['room_id'], 'room_other' => $updated['room_other'], 'changed' => true,
                ]);
            }
            return $updated;
        });
    }

    // ------------------------------------------------------------------
    // QR attendance (account QR, decision Dec 5 2026)
    // ------------------------------------------------------------------

    /** Teacher turns QR mode OFF / TEACHER / TEACHER_MAYOR for an open session. */
    public static function setQrMode(User $user, int $sessionId, string $mode): array
    {
        $session = AttendanceSession::findOrFail($sessionId, 'Attendance session');
        self::assertTeacher($user, $session);
        self::assertOpen($session);
        AttendanceSession::update($sessionId, ['qr_mode' => $mode, 'qr_opened_at' => $mode === 'OFF' ? null : date('Y-m-d H:i:s')]);
        return AttendanceSession::find($sessionId);
    }

    /**
     * Scan one account QR. Allowed for the teacher, or for the section's mayor
     * when the teacher opened TEACHER_MAYOR mode. Marks PRESENT, or LATE after
     * qr_late_after_minutes. Returns only what the scanner needs to see.
     */
    public static function scan(User $user, int $sessionId, string $payload): array
    {
        $session = AttendanceSession::findOrFail($sessionId, 'Attendance session');
        self::assertOpen($session);
        $isTeacher = Scope::isTeacherOf($user, $session);
        $isMayor = Scope::isMayorOf($user, ['mayor_id' => $session['mayor_id']]);
        if ($session['qr_mode'] === 'OFF') {
            throw HttpException::conflict('QR mode is off for this session. The teacher must open it first.', 'QR_MODE_OFF');
        }
        if (!$isTeacher && !($isMayor && $session['qr_mode'] === 'TEACHER_MAYOR')) {
            throw HttpException::forbidden('Only the teacher, or the mayor after the teacher opens QR mode for mayors, can scan for this session.');
        }

        $token = str_starts_with($payload, QrService::PREFIX) ? substr($payload, strlen(QrService::PREFIX)) : $payload;
        $student = Database::getInstance()->fetch(
            'SELECT id, first_name, middle_name, last_name, suffix FROM users WHERE qr_token = ?',
            [$token]
        );
        if ($student === null) {
            throw new HttpException(404, 'Unknown QR code.', [], 'QR_UNKNOWN');
        }
        $enrolled = Database::getInstance()->fetchValue(
            "SELECT 1 FROM enrollments WHERE student_id = ? AND offering_id = ? AND status = 'ACTIVE'",
            [$student['id'], $session['offering_id']]
        );
        if (!$enrolled) {
            throw new HttpException(422, NameFormatter::firstLast($student) . ' is not enrolled in this class.', [], 'NOT_ENROLLED');
        }

        $late = SettingsService::int('qr_late_after_minutes', 15);
        $deadline = strtotime($session['session_date'] . ' ' . $session['start_time']) + $late * 60;
        $status = time() > $deadline ? 'LATE' : 'PRESENT';
        Database::getInstance()->execute(
            "INSERT INTO attendance_records (session_id, student_id, status, method, marked_by)
             VALUES (?, ?, ?, 'QR', ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), method = 'QR', marked_by = VALUES(marked_by)",
            [$sessionId, $student['id'], $status, $user->id]
        );
        AuditLogger::log(AuditLogger::ATTENDANCE_SCAN, 'attendance_session', $sessionId, ['student_id' => (int) $student['id'], 'by' => $isTeacher ? 'teacher' : 'mayor']);
        return ['scanned' => NameFormatter::firstLast($student), 'status' => $status, 'session_id' => $sessionId];
    }

    /** For a mayor: open sessions of their section where QR mode allows them (no lists, no names). */
    public static function qrSessionsForMayor(User $user): array
    {
        return Database::getInstance()->fetchAll(
            "SELECT t.id, t.session_date, t.start_time, t.end_time, s.code AS section_code, sub.code AS subject_code, sub.title AS subject_title
               FROM attendance_sessions t
               JOIN offerings o ON o.id = t.offering_id
               JOIN sections s ON s.id = o.section_id
               JOIN subjects sub ON sub.id = o.subject_id
              WHERE s.mayor_id = ? AND t.status = 'OPEN' AND t.qr_mode = 'TEACHER_MAYOR'
              ORDER BY t.session_date DESC, t.start_time DESC",
            [$user->id]
        );
    }

    /**
     * Mark many students at once:
     *   [{"student_id": 7, "status": "LATE", "remarks": "10 min"}, ...]
     */
    public static function mark(User $user, int $sessionId, array $records): array
    {
        $session = AttendanceSession::findOrFail($sessionId, 'Attendance session');
        self::assertTeacher($user, $session);
        self::assertOpen($session);

        return Database::getInstance()->transaction(function (Database $db) use ($user, $session, $records) {
            foreach ($records as $i => $record) {
                $studentId = (int) ($record['student_id'] ?? 0);
                $status = strtoupper((string) ($record['status'] ?? ''));
                if (!in_array($status, self::STATUSES, true)) {
                    throw new ValidationException(["records.$i.status" => ['Must be PRESENT, ABSENT, LATE or EXCUSED.']]);
                }
                $enrolled = $db->fetchValue(
                    "SELECT 1 FROM enrollments WHERE student_id = ? AND offering_id = ? AND status = 'ACTIVE'",
                    [$studentId, $session['offering_id']]
                );
                if (!$enrolled) {
                    throw new ValidationException(["records.$i.student_id" => ['Student is not enrolled in this offering.']]);
                }
                $remarks = isset($record['remarks']) ? mb_substr(trim((string) $record['remarks']), 0, 255) : null;
                $db->execute(
                    'INSERT INTO attendance_records (session_id, student_id, status, remarks, marked_by)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), marked_by = VALUES(marked_by)',
                    [$session['id'], $studentId, $status, $remarks, $user->id]
                );
            }
            [$rows] = AttendanceRecord::list(['session_id' => $session['id'], 'per_page' => 100]);
            return $rows;
        });
    }

    public static function updateRecord(User $user, int $recordId, array $data): array
    {
        $record = AttendanceRecord::findOrFail($recordId, 'Attendance record');
        self::assertTeacher($user, $record);
        self::assertOpen(['status' => $record['session_status']]);
        AttendanceRecord::update($recordId, $data + ['marked_by' => $user->id]);
        return AttendanceRecord::find($recordId);
    }

    public static function deleteRecord(User $user, int $recordId): void
    {
        $record = AttendanceRecord::findOrFail($recordId, 'Attendance record');
        self::assertTeacher($user, $record);
        self::assertOpen(['status' => $record['session_status']]);
        AttendanceRecord::delete($recordId);
    }

    public static function deleteSession(User $user, int $sessionId): void
    {
        $session = AttendanceSession::findOrFail($sessionId, 'Attendance session');
        self::assertTeacher($user, $session);
        self::assertOpen($session);
        Database::getInstance()->transaction(function () use ($user, $sessionId) {
            // Give rooms back first: the overwrite rows would otherwise be deleted by
            // the cascade and leave the original bookings OVERWRITTEN for good.
            OverwriteService::undoForSession($sessionId, $user);
            // Records and the automatic MOVED change go with it (ON DELETE CASCADE).
            AttendanceSession::delete($sessionId);
        });
    }

    private static function assertOpen(array $session): void
    {
        if ($session['status'] !== 'OPEN') {
            throw HttpException::conflict('This attendance session is closed. Reopen it first to make changes.');
        }
    }
}
