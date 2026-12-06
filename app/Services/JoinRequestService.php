<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;
use App\Models\JoinRequest;
use App\Models\Offering;
use App\Models\Section;

/**
 * Join requests
 *   REGULAR   = join a whole section  -> on confirm, enrolled in EVERY offering of the section
 *   IRREGULAR = join one offering     -> on confirm, enrolled in that offering only
 *
 * Who may CONFIRM / REJECT:
 *   - the batch adviser of the section
 *   - the assigned teacher (irregular: of that offering; regular: of any offering in the section)
 *   - the mayor of the section
 *   - admin
 * Nobody may decide their own request.
 *
 * No personal schedule-conflict check is done on purpose (program rule):
 * a student may join even if two classes overlap.
 */
final class JoinRequestService
{
    public static function create(User $student, array $data): array
    {
        if (!$student->can('joins.request')) {
            throw HttpException::forbidden('Only students can send join requests.');
        }
        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($student, $data) {
            if ($data['request_type'] === 'REGULAR') {
                $section = Section::findOrFail((int) $data['section_id'], 'Section');
                self::assertTermOpen((int) $section['term_id']);

                // A regular student belongs to one section per term.
                $other = $db->fetch(
                    "SELECT s.code FROM join_requests jr JOIN sections s ON s.id = jr.section_id
                      WHERE jr.student_id = ? AND jr.request_type = 'REGULAR' AND jr.status IN ('PENDING','CONFIRMED')
                        AND s.term_id = ?",
                    [$student->id, $section['term_id']]
                );
                if ($other !== null) {
                    throw HttpException::conflict("You already have a regular request/membership for {$other['code']} this term.");
                }
                $target = ['section_id' => (int) $section['id'], 'offering_id' => null];
            } else {
                $offering = Offering::findOrFail((int) $data['offering_id'], 'Offering');
                self::assertTermOpen((int) $offering['term_id']);

                if ($db->fetchValue("SELECT 1 FROM enrollments WHERE student_id = ? AND offering_id = ? AND status = 'ACTIVE'", [$student->id, $offering['id']])) {
                    throw HttpException::conflict('You are already enrolled in this offering.');
                }
                if ($db->fetchValue("SELECT 1 FROM join_requests WHERE student_id = ? AND offering_id = ? AND status = 'PENDING'", [$student->id, $offering['id']])) {
                    throw HttpException::conflict('You already have a pending request for this offering.');
                }
                self::assertCapacity($offering);
                $target = ['section_id' => null, 'offering_id' => (int) $offering['id']];
            }

            $id = JoinRequest::create([
                'student_id'   => $student->id,
                'request_type' => $data['request_type'],
                'section_id'   => $target['section_id'],
                'offering_id'  => $target['offering_id'],
                'message'      => $data['message'] ?? null,
            ]);
            AuditLogger::log(AuditLogger::JOIN_REQUEST, 'join_request', $id, ['type' => $data['request_type']] + array_filter($target));
            $request = JoinRequest::find($id);
            // Tell the people who can confirm it: the section's adviser and mayor, and the teacher(s).
            $deciders = $db->fetchAll(
                'SELECT s.adviser_id, s.mayor_id, o.teacher_id FROM sections s LEFT JOIN offerings o ON o.section_id = s.id
                  WHERE ' . ($target['section_id'] !== null ? 's.id = ?' : 'o.id = ?'),
                [$target['section_id'] ?? $target['offering_id']]
            );
            $who = NameFormatter::lastFirst($student->row);
            NotificationService::notifyMany(
                array_diff(array_merge(array_column($deciders, 'adviser_id'), array_column($deciders, 'mayor_id'), array_column($deciders, 'teacher_id')), [$student->id]),
                'JOIN_REQUEST', "Join request: $who", ($request['section_code'] ?? '') . ' ' . ($request['subject_code'] ?? '') . ' — waiting for confirmation.', "/join-requests/$id"
            );
            return $request;
        });
    }

    /** Can $user confirm/reject this request? */
    public static function canDecide(User $user, array $request): bool
    {
        if ((int) $request['student_id'] === $user->id) {
            return false; // never your own request (e.g. a mayor joining another section)
        }
        if ($user->isAdmin()) {
            return true;
        }
        if (!$user->can('joins.confirm')) {
            return false;
        }
        $section = ['adviser_id' => $request['adviser_id'], 'mayor_id' => $request['mayor_id']];
        if (Scope::isAdviserOf($user, $section) || Scope::isMayorOf($user, $section)) {
            return true;
        }
        return $request['request_type'] === 'IRREGULAR'
            ? Scope::isTeacherOf($user, ['teacher_id' => $request['teacher_id']])
            : Scope::teachesInSection($user, (int) $request['target_section_id']);
    }

    public static function confirm(User $user, int $id, ?string $note): array
    {
        return Database::getInstance()->transaction(function (Database $db) use ($user, $id, $note) {
            $request = self::lockPending($db, $id, $user);

            // Which offerings does this request enroll the student in?
            if ($request['request_type'] === 'REGULAR') {
                $offeringIds = array_column(
                    $db->fetchAll('SELECT id FROM offerings WHERE section_id = ?', [$request['section_id']]),
                    'id'
                );
            } else {
                self::assertCapacity(Offering::find((int) $request['offering_id']));
                $offeringIds = [(int) $request['offering_id']];
            }

            foreach ($offeringIds as $offeringId) {
                EnrollmentService::upsertActive($db, (int) $request['student_id'], (int) $offeringId, $id, $user->id);
            }

            $db->execute(
                "UPDATE join_requests SET status = 'CONFIRMED', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?",
                [$user->id, $note, $id]
            );
            AuditLogger::log(AuditLogger::JOIN_CONFIRM, 'join_request', $id, [
                'student_id'   => (int) $request['student_id'],
                'section'      => $request['section_code'],
                'enrolled_in'  => array_map('intval', $offeringIds),
                'confirmed_as' => self::actingAs($user, $request),
            ]);
            NotificationService::notify((int) $request['student_id'], 'JOIN_CONFIRMED', 'You are in ' . $request['section_code'],
                ($request['request_type'] === 'REGULAR' ? 'Your section' : ($request['subject_code'] ?? 'The subject')) . ' now shows on My Schedule.', '/me/schedule');
            return JoinRequest::find($id);
        });
    }

    public static function reject(User $user, int $id, ?string $note): array
    {
        return Database::getInstance()->transaction(function (Database $db) use ($user, $id, $note) {
            $request = self::lockPending($db, $id, $user);
            $db->execute(
                "UPDATE join_requests SET status = 'REJECTED', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?",
                [$user->id, $note, $id]
            );
            AuditLogger::log(AuditLogger::JOIN_REJECT, 'join_request', $id, [
                'student_id' => (int) $request['student_id'],
                'note'       => $note,
                'rejected_as' => self::actingAs($user, $request),
            ]);
            NotificationService::notify((int) $request['student_id'], 'JOIN_REJECTED', 'Join request declined: ' . $request['section_code'],
                $note ?: 'Ask your batch adviser if this is a mistake.', '/join-requests');
            return JoinRequest::find($id);
        });
    }

    /** Student withdraws their own pending request. */
    public static function cancel(User $user, int $id): array
    {
        return Database::getInstance()->transaction(function (Database $db) use ($user, $id) {
            $request = JoinRequest::findOrFail($id, 'Join request');
            if ((int) $request['student_id'] !== $user->id) {
                throw HttpException::forbidden('You can only cancel your own request.');
            }
            if ($request['status'] !== 'PENDING') {
                throw HttpException::conflict('Only pending requests can be cancelled.');
            }
            $db->execute("UPDATE join_requests SET status = 'CANCELLED' WHERE id = ? AND status = 'PENDING'", [$id]);
            AuditLogger::log(AuditLogger::JOIN_CANCEL, 'join_request', $id);
            return JoinRequest::find($id);
        });
    }

    /**
     * Row lock (SELECT ... FOR UPDATE) so two people pressing "Confirm"
     * at the same time cannot both process the same request.
     */
    private static function lockPending(Database $db, int $id, User $user): array
    {
        $db->fetch('SELECT id FROM join_requests WHERE id = ? FOR UPDATE', [$id]);
        $request = JoinRequest::findOrFail($id, 'Join request');
        if (!self::canDecide($user, $request)) {
            throw HttpException::forbidden('Only the batch adviser, the assigned teacher or the section mayor can decide this request.');
        }
        if ($request['status'] !== 'PENDING') {
            throw HttpException::conflict("This request is already {$request['status']}.");
        }
        return $request;
    }

    private static function actingAs(User $user, array $request): string
    {
        return match (true) {
            $user->isAdmin()                                            => 'ADMIN',
            Scope::isAdviserOf($user, ['adviser_id' => $request['adviser_id']]) => 'BATCH_ADVISER',
            Scope::isMayorOf($user, ['mayor_id' => $request['mayor_id']])       => 'MAYOR',
            default                                                     => 'TEACHER',
        };
    }

    private static function assertTermOpen(int $termId): void
    {
        $open = Database::getInstance()->fetchValue('SELECT end_date >= CURDATE() FROM terms WHERE id = ?', [$termId]);
        if (!$open) {
            throw HttpException::conflict('This term has already ended.');
        }
    }

    private static function assertCapacity(array $offering): void
    {
        if ($offering['capacity'] !== null && (int) $offering['enrolled_count'] >= (int) $offering['capacity']) {
            throw HttpException::conflict('This offering is full.');
        }
    }

    /**
     * Visibility rule for GET /join-requests, as an extra WHERE clause.
     * Returns [sql, params]. Admin/program head see everything.
     */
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
        if ($user->hasRole('MAYOR')) {
            $or[] = 's.mayor_id = ?';
            $params[] = $user->id;
        }
        if ($user->hasRole('FACULTY')) {
            $or[] = 'o.teacher_id = ?';
            $or[] = "(t.request_type = 'REGULAR' AND EXISTS (SELECT 1 FROM offerings o2 WHERE o2.section_id = s.id AND o2.teacher_id = ?))";
            array_push($params, $user->id, $user->id);
        }
        return [implode(' OR ', $or), $params];
    }
}
