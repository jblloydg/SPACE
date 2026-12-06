<?php

declare(strict_types=1);

namespace App\Models;

final class Enrollment extends Model
{
    protected static string $table = 'enrollments';
    protected static array $columns = ['student_id', 'offering_id', 'join_request_id', 'status', 'enrolled_by', 'removed_by', 'removed_at', 'removal_reason'];
    protected static array $filters = [
        'offering_id' => 't.offering_id',
        'student_id'  => 't.student_id',
        'status'      => 't.status',
        'section_id'  => 'o.section_id',
        'term_id'     => 's.term_id',
    ];
    protected static array $searchable = ['u.last_name', 'u.first_name', 'sp.student_id'];
    protected static string $orderBy = 'u.last_name, u.first_name';

    protected static function baseSelect(): string
    {
        return "SELECT t.*, u.last_name, u.first_name, u.middle_name, u.suffix, u.email, sp.student_id AS student_number,
                       o.section_id, o.teacher_id, s.code AS section_code, s.adviser_id, s.mayor_id, s.term_id,
                       sub.code AS subject_code, sub.title AS subject_title
                  FROM enrollments t
                  JOIN users u ON u.id = t.student_id
                  LEFT JOIN student_profiles sp ON sp.user_id = t.student_id
                  JOIN offerings o ON o.id = t.offering_id
                  JOIN sections s ON s.id = o.section_id
                  JOIN subjects sub ON sub.id = o.subject_id";
    }
}
