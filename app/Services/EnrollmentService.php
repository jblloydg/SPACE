<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\UserModel;

/**
 * Enrollment = a student's seat in an offering.
 *
 * REMOVE: batch adviser of the section or the assigned teacher (or admin).
 *         The MAYOR CANNOT remove — mayors only confirm.
 * Removal is a soft delete (status = REMOVED) to keep history and attendance.
 */
final class EnrollmentService
{
    /**
     * Insert, or re-activate a previously removed row.
     * (UNIQUE(student_id, offering_id) makes ON DUPLICATE KEY UPDATE fire.)
     */
    public static function upsertActive(Database $db, int $studentId, int $offeringId, ?int $joinRequestId, int $byUserId): void
    {
        $db->execute(
            "INSERT INTO enrollments (student_id, offering_id, join_request_id, status, enrolled_by)
             VALUES (?, ?, ?, 'ACTIVE', ?)
             ON DUPLICATE KEY UPDATE
                 status = 'ACTIVE',
                 join_request_id = VALUES(join_request_id),
                 enrolled_by = VALUES(enrolled_by),
                 enrolled_at = NOW(),
                 removed_by = NULL, removed_at = NULL, removal_reason = NULL",
            [$studentId, $offeringId, $joinRequestId, $byUserId]
        );
    }

    public static function canRemove(User $user, array $enrollment): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if (!$user->can('enrollments.remove')) {
            return false; // students and mayors stop here
        }
        return Scope::isAdviserOf($user, $enrollment) || Scope::isTeacherOf($user, $enrollment);
    }

    public static function remove(User $user, int $enrollmentId, ?string $reason): array
    {
        $enrollment = Enrollment::findOrFail($enrollmentId, 'Enrollment');
        if (!self::canRemove($user, $enrollment)) {
            throw HttpException::forbidden('Only the batch adviser or the assigned teacher can remove a student.');
        }
        if ($enrollment['status'] === 'REMOVED') {
            throw HttpException::conflict('This student was already removed.');
        }
        return Database::getInstance()->transaction(function (Database $db) use ($user, $enrollment, $reason) {
            $db->execute(
                "UPDATE enrollments SET status = 'REMOVED', removed_by = ?, removed_at = NOW(), removal_reason = ? WHERE id = ?",
                [$user->id, $reason, $enrollment['id']]
            );
            AuditLogger::log(AuditLogger::ENROLLMENT_REMOVE, 'enrollment', (int) $enrollment['id'], [
                'student_id'  => (int) $enrollment['student_id'],
                'offering_id' => (int) $enrollment['offering_id'],
                'section'     => $enrollment['section_code'],
                'subject'     => $enrollment['subject_code'],
                'reason'      => $reason,
            ]);
            NotificationService::notify((int) $enrollment['student_id'], 'ENROLLMENT_REMOVED',
                "Removed from {$enrollment['subject_code']} {$enrollment['section_code']}", $reason ?: 'Ask the teacher or batch adviser if this is a mistake.', '/me/schedule');
            return Enrollment::find((int) $enrollment['id']);
        });
    }

    /** Direct add (no join request) by the section's adviser or an admin. */
    public static function add(User $user, int $studentId, int $offeringId): array
    {
        $offering = Offering::findOrFail($offeringId, 'Offering');
        $allowed = $user->isAdmin() || ($user->can('enrollments.manage') && Scope::isAdviserOf($user, $offering));
        if (!$allowed) {
            throw HttpException::forbidden('Only the batch adviser of this section or an admin can add students directly.');
        }
        if (!UserModel::hasRole($studentId, 'STUDENT')) {
            throw new ValidationException(['student_id' => ['That user is not a student.']]);
        }
        return Database::getInstance()->transaction(function (Database $db) use ($user, $studentId, $offering) {
            self::upsertActive($db, $studentId, (int) $offering['id'], null, $user->id);
            $id = (int) $db->fetchValue('SELECT id FROM enrollments WHERE student_id = ? AND offering_id = ?', [$studentId, $offering['id']]);
            AuditLogger::log(AuditLogger::ENROLLMENT_ADD, 'enrollment', $id, ['student_id' => $studentId, 'offering_id' => (int) $offering['id']]);
            return Enrollment::find($id);
        });
    }

    /** Who may see an enrollment list / row. */
    public static function visibilityScope(User $user): array
    {
        if (Scope::oversees($user)) {
            return ['', []];
        }
        $or = ['t.student_id = ?'];
        $params = [$user->id];
        if ($user->hasRole('BATCH_ADVISER')) {
            $or[] = 's.adviser_id = ?';
            $params[] = $user->id;
        }
        if ($user->hasRole('FACULTY')) {
            $or[] = 'o.teacher_id = ?';
            $params[] = $user->id;
        }
        if ($user->hasRole('MAYOR')) {
            $or[] = 's.mayor_id = ?';
            $params[] = $user->id;
        }
        return [implode(' OR ', $or), $params];
    }
}
