<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Models\Offering;
use App\Models\Section;
use App\Models\UserModel;

/**
 * Offering claims: a faculty member claims an unassigned offering.
 *
 * FIRST CLAIM WINS — how it is guaranteed:
 *   UPDATE offerings SET teacher_id = me WHERE id = ? AND teacher_id IS NULL
 * This is ONE atomic statement. If two teachers click "Claim" at the same
 * moment, InnoDB locks the row for the first UPDATE; the second UPDATE then
 * sees teacher_id is no longer NULL and changes 0 rows. We check rowCount()
 * to know who won — no race condition, no double booking.
 */
final class ClaimService
{
    public static function claim(User $user, int $offeringId): array
    {
        if (!$user->can('offerings.claim')) {
            throw HttpException::forbidden('Only faculty members can claim offerings.');
        }
        $offering = Offering::findOrFail($offeringId, 'Offering');

        return Database::getInstance()->transaction(function (Database $db) use ($user, $offering) {
            $won = $db->execute(
                'UPDATE offerings SET teacher_id = ?, claimed_at = NOW() WHERE id = ? AND teacher_id IS NULL',
                [$user->id, $offering['id']]
            ) === 1;

            if (!$won) {
                $current = Offering::find((int) $offering['id']);
                if ((int) $current['teacher_id'] === $user->id) {
                    throw HttpException::conflict('You already claimed this offering.');
                }
                throw HttpException::conflict("Already claimed by {$current['teacher_name']}.");
            }

            AuditLogger::log(AuditLogger::OFFERING_CLAIM, 'offering', (int) $offering['id'], [
                'section' => $offering['section_code'],
                'subject' => $offering['subject_code'],
            ]);
            return Offering::find((int) $offering['id']);
        });
    }

    /** Teacher gives up their own claim (only before any attendance was taken). */
    public static function unclaim(User $user, int $offeringId): array
    {
        $offering = Offering::findOrFail($offeringId, 'Offering');
        if ((int) $offering['teacher_id'] !== $user->id) {
            throw HttpException::forbidden('You can only unclaim an offering you claimed.');
        }
        $db = Database::getInstance();
        if ($db->fetchValue('SELECT 1 FROM attendance_sessions WHERE offering_id = ? LIMIT 1', [$offeringId])) {
            throw HttpException::conflict('Attendance has already been taken; ask the adviser to reassign instead.');
        }
        return $db->transaction(function (Database $db) use ($offering, $user) {
            $db->execute('UPDATE offerings SET teacher_id = NULL, claimed_at = NULL WHERE id = ? AND teacher_id = ?', [$offering['id'], $user->id]);
            AuditLogger::log(AuditLogger::OFFERING_UNCLAIM, 'offering', (int) $offering['id']);
            return Offering::find((int) $offering['id']);
        });
    }

    /** Batch adviser of the section (or admin) sets/changes/clears the teacher. */
    public static function reassign(User $user, int $offeringId, ?int $newTeacherId, ?string $reason): array
    {
        $offering = Offering::findOrFail($offeringId, 'Offering');
        $section = Section::findOrFail((int) $offering['section_id'], 'Section');

        $allowed = $user->isAdmin() || (Scope::isAdviserOf($user, $section) && $user->can('offerings.reassign'));
        if (!$allowed) {
            throw HttpException::forbidden('Only the batch adviser of this section or an admin can reassign.');
        }
        if ($newTeacherId !== null && !UserModel::hasRole($newTeacherId, 'FACULTY')) {
            throw new ValidationException(['teacher_id' => ['The new teacher must have the Faculty role.']]);
        }

        return Database::getInstance()->transaction(function (Database $db) use ($offering, $newTeacherId, $reason) {
            $db->execute(
                'UPDATE offerings SET teacher_id = ?, claimed_at = IF(? IS NULL, NULL, NOW()) WHERE id = ?',
                [$newTeacherId, $newTeacherId, $offering['id']]
            );
            AuditLogger::log(AuditLogger::OFFERING_REASSIGN, 'offering', (int) $offering['id'], [
                'from_teacher_id' => $offering['teacher_id'] === null ? null : (int) $offering['teacher_id'],
                'to_teacher_id'   => $newTeacherId,
                'reason'          => $reason,
            ]);
            return Offering::find((int) $offering['id']);
        });
    }
}
