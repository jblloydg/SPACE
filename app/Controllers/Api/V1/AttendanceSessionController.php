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
 *   GET    /room-suggestion?offering_id=1&date=2026-12-07&start_time=08:00   pre-fill the room used
 *   POST   {"offering_id":1,"session_date":"2026-12-07","start_time":"08:00","end_time":"10:00",
 *           "room_id":1  (or "room_other":"Covered court"),  "default_status":"PRESENT"}
 *   POST   /{id}/records  {"records":[{"student_id":7,"status":"LATE","remarks":"10 min"}]}
 *   PUT    /{id}          {"status":"CLOSED"} lock the session · {"room_id":3} change the room used
 *   PUT    /{id}/qr-mode  {"mode":"OFF|TEACHER|TEACHER_MAYOR"}
 *   POST   /{id}/scan     {"qr":"SPACE-QR:…"}   teacher, or mayor in TEACHER_MAYOR mode
 *   GET    /qr-open       mayor: sessions open for their QR scanning (no lists)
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
            'start_time'      => 'required|time|grid',
            'end_time'        => 'nullable|time|grid',
            'room_id'         => 'nullable|int',
            'room_other'      => 'nullable|string|max:100',
            'topic'           => 'nullable|string|max:255',
            'default_status'  => 'nullable|in:PRESENT,ABSENT,LATE,EXCUSED',
        ]);
        $this->created(AttendanceService::createSession($this->user(), $data));
    }

    public function update(string $id): void
    {
        $data = $this->validate([
            'session_date' => 'nullable|date',
            'start_time'   => 'nullable|time|grid',
            'end_time'     => 'nullable|time|grid',
            'room_id'      => 'nullable|int',
            'room_other'   => 'nullable|string|max:100',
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

    /** GET /attendance-sessions/room-suggestion?offering_id=&date=&start_time= */
    public function roomSuggestion(): void
    {
        $q = $this->request;
        $offeringId = (int) $q->query('offering_id', 0);
        $date = (string) $q->query('date', date('Y-m-d'));
        if ($offeringId <= 0 || !\App\Core\Validator::isDate($date)) {
            throw new ValidationException(['offering_id' => ['offering_id and a date (YYYY-MM-DD) are required.']]);
        }
        $this->json(AttendanceService::roomSuggestion($this->user(), $offeringId, $date, $q->query('start_time')));
    }

    /** PUT /attendance-sessions/{id}/qr-mode {"mode":"TEACHER_MAYOR"} */
    public function qrMode(string $id): void
    {
        // false = full validation even though this is a PUT: "mode" is always required.
        $data = $this->validate(['mode' => 'required|in:OFF,TEACHER,TEACHER_MAYOR'], false);
        $this->json(AttendanceService::setQrMode($this->user(), (int) $id, $data['mode']));
    }

    /** POST /attendance-sessions/{id}/scan {"qr":"SPACE-QR:…"} */
    public function scan(string $id): void
    {
        $data = $this->validate(['qr' => 'required|string|max:120']);
        $this->json(AttendanceService::scan($this->user(), (int) $id, $data['qr']));
    }

    /** GET /attendance-sessions/qr-open — for mayors */
    public function qrOpen(): void
    {
        $this->json(AttendanceService::qrSessionsForMayor($this->user()));
    }
}
