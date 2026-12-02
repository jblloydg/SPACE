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
        $default = $data['default_status'] ?? 'PRESENT';

        return Database::getInstance()->transaction(function (Database $db) use ($user, $data, $offering, $default) {
            $sessionId = AttendanceSession::create([
                'offering_id'     => $offering['id'],
                'meeting_slot_id' => $data['meeting_slot_id'] ?? null,
                'session_date'    => $data['session_date'],
                'start_time'      => $data['start_time'],
                'end_time'        => $data['end_time'] ?? null,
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
            return AttendanceSession::find($sessionId);
        });
    }

    public static function updateSession(User $user, int $sessionId, array $data): array
    {
        $session = AttendanceSession::findOrFail($sessionId, 'Attendance session');
        self::assertTeacher($user, $session);
        AttendanceSession::update($sessionId, $data);
        return AttendanceSession::find($sessionId);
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
        AttendanceSession::delete($sessionId); // records go with it (ON DELETE CASCADE)
    }

    private static function assertOpen(array $session): void
    {
        if ($session['status'] !== 'OPEN') {
            throw HttpException::conflict('This attendance session is closed. Reopen it first to make changes.');
        }
    }
}
