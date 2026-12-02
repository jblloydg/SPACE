<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Services\AttendanceService;

/**
 * /api/v1/attendance-sessions
 *   POST   {"offering_id":1,"session_date":"2026-12-07","start_time":"08:00","default_status":"PRESENT"}
 *   POST   /{id}/records  {"records":[{"student_id":7,"status":"LATE","remarks":"10 min"}]}
 *   PUT    /{id}          {"status":"CLOSED"}   lock the session
 */
final class AttendanceSessionController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        if ($user->can('attendance.view_any')) {
            [$rows, $meta] = AttendanceSession::list($this->query());
        } elseif ($user->hasRole('FACULTY')) {
            [$rows, $meta] = AttendanceSession::list($this->query(), 'o.teacher_id = ? OR s.adviser_id = ?', [$user->id, $user->id]);
        } else {
            throw HttpException::forbidden('Students can see their own attendance under /attendance-records.');
        }
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $session = AttendanceSession::findOrFail((int) $id, 'Attendance session');
        if (!AttendanceService::canView($this->user(), $session)) {
            throw HttpException::forbidden();
        }
        [$session['records']] = AttendanceRecord::list(['session_id' => (int) $id, 'per_page' => 100]);
        $this->json($session);
    }

    public function store(): void
    {
        $data = $this->validate([
            'offering_id'     => 'required|int|exists:offerings,id',
            'meeting_slot_id' => 'nullable|int',
            'session_date'    => 'required|date',
            'start_time'      => 'required|time',
            'end_time'        => 'nullable|time',
            'topic'           => 'nullable|string|max:255',
            'default_status'  => 'nullable|in:PRESENT,ABSENT,LATE,EXCUSED',
        ]);
        if (isset($data['end_time']) && $data['end_time'] <= $data['start_time']) {
            throw new ValidationException(['end_time' => ['End time must be after the start time.']]);
        }
        $this->created(AttendanceService::createSession($this->user(), $data));
    }

    public function update(string $id): void
    {
        $data = $this->validate([
            'session_date' => 'nullable|date',
            'start_time'   => 'nullable|time',
            'end_time'     => 'nullable|time',
            'topic'        => 'nullable|string|max:255',
            'status'       => 'nullable|in:OPEN,CLOSED',
        ]);
        $this->json(AttendanceService::updateSession($this->user(), (int) $id, $data));
    }

    public function destroy(string $id): void
    {
        AttendanceService::deleteSession($this->user(), (int) $id);
        $this->noContent();
    }

    /** POST /attendance-sessions/{id}/records — mark many at once. */
    public function mark(string $id): void
    {
        $records = $this->request->input('records');
        if (!is_array($records) || $records === []) {
            throw new ValidationException(['records' => ['Send a non-empty list of {student_id, status, remarks}.']]);
        }
        $this->json(AttendanceService::mark($this->user(), (int) $id, $records));
    }
}
