<?php

declare(strict_types=1);

namespace App\Models;

final class JoinRequest extends Model
{
    protected static string $table = 'join_requests';
    protected static array $columns = ['student_id', 'request_type', 'section_id', 'offering_id', 'status', 'message', 'decided_by', 'decided_at', 'decision_note'];
    protected static array $filters = [
        'status'       => 't.status',
        'request_type' => 't.request_type',
        'student_id'   => 't.student_id',
        'offering_id'  => 't.offering_id',
        'section_id'   => 's.id',   // works for both types (see COALESCE join)
        'term_id'      => 's.term_id',
    ];
    protected static array $searchable = ['u.last_name', 'u.first_name', 'sp.student_id', 's.code'];
    protected static string $orderBy = "FIELD(t.status, 'PENDING') DESC, t.created_at DESC";

    /**
     * A REGULAR request points at a section; an IRREGULAR one at an offering.
     * COALESCE(...) resolves both to "the section involved", so one query
     * serves both types.
     */
    protected static function baseSelect(): string
    {
        return "SELECT t.*, u.last_name, u.first_name, u.email, sp.student_id AS student_number,
                       s.id AS target_section_id, s.code AS section_code, s.term_id, s.adviser_id, s.mayor_id,
                       o.teacher_id, sub.code AS subject_code, sub.title AS subject_title
                  FROM join_requests t
                  JOIN users u ON u.id = t.student_id
                  LEFT JOIN student_profiles sp ON sp.user_id = t.student_id
                  LEFT JOIN offerings o ON o.id = t.offering_id
                  LEFT JOIN subjects sub ON sub.id = o.subject_id
                  JOIN sections s ON s.id = COALESCE(t.section_id, o.section_id)";
    }
}
