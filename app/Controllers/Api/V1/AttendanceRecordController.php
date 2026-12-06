<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\HttpException;
use App\Models\AttendanceRecord;
use App\Services\AttendanceService;

/**
 * /api/v1/attendance-records
 * Students only ever see their own rows; teachers see their offerings;
 * advisers their sections; program head/admin everything.
 */
final class AttendanceRecordController extends Controller
{
    public function index(): void
    {
        [$sql, $params] = $this->scope();
        [$rows, $meta] = AttendanceRecord::list($this->query(), $sql, $params);
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        [$sql, $params] = $this->scope();
        $where = 't.id = ?' . ($sql !== '' ? " AND ($sql)" : '');
        [$rows] = AttendanceRecord::list([], $where, [(int) $id, ...$params]);
        $this->json($rows[0] ?? throw HttpException::notFound('Attendance record'));
    }

    /** Single record: {"session_id":1,"student_id":7,"status":"ABSENT","remarks":"..."} */
    public function store(): void
    {
        $data = $this->validate([
            'session_id' => 'required|int|exists:attendance_sessions,id',
            'student_id' => 'required|int',
            'status'     => 'required|in:PRESENT,ABSENT,LATE,EXCUSED',
            'remarks'    => 'nullable|string|max:255',
        ]);
        $rows = AttendanceService::mark($this->user(), $data['session_id'], [$data]);
        $mine = array_values(array_filter($rows, static fn ($r) => (int) $r['student_id'] === $data['student_id']));
        $this->created($mine[0] ?? null);
    }

    public function update(string $id): void
    {
        $data = $this->validate([
            'status'  => 'nullable|in:PRESENT,ABSENT,LATE,EXCUSED',
            'remarks' => 'nullable|string|max:255',
        ]);
        $this->json(AttendanceService::updateRecord($this->user(), (int) $id, $data));
    }

    public function destroy(string $id): void
    {
        AttendanceService::deleteRecord($this->user(), (int) $id);
        $this->noContent();
    }

    private function scope(): array
    {
        $user = $this->user();
        if ($user->can('attendance.view_any')) {
            return ['', []];
        }
        $or = ['t.student_id = ?'];
        $params = [$user->id];
        if ($user->hasRole('FACULTY')) {
            $or[] = 'o.teacher_id = ?';
            $params[] = $user->id;
        }
        return [implode(' OR ', $or), $params];
    }
}
