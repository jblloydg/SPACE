<?php

declare(strict_types=1);

namespace App\Models;

final class AttendanceRecord extends Model
{
    protected static string $table = 'attendance_records';
    protected static array $columns = ['session_id', 'student_id', 'status', 'method', 'remarks', 'marked_by'];
    protected static array $filters = [
        'session_id'  => 't.session_id',
        'student_id'  => 't.student_id',
        'status'      => 't.status',
        'offering_id' => 'ats.offering_id',
    ];
    protected static string $orderBy = 'ats.session_date DESC, u.last_name, u.first_name';

    protected static function baseSelect(): string
    {
        return "SELECT t.*, u.last_name, u.first_name, u.middle_name, sp.student_id AS student_number,
                       ats.offering_id, ats.session_date, ats.start_time, ats.status AS session_status,
                       o.teacher_id, s.adviser_id, sub.code AS subject_code
                  FROM attendance_records t
                  JOIN users u ON u.id = t.student_id
                  LEFT JOIN student_profiles sp ON sp.user_id = t.student_id
                  JOIN attendance_sessions ats ON ats.id = t.session_id
                  JOIN offerings o ON o.id = ats.offering_id
                  JOIN sections s ON s.id = o.section_id
                  JOIN subjects sub ON sub.id = o.subject_id";
    }
}
