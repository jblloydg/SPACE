<?php

declare(strict_types=1);

namespace App\Patterns\Strategy\ReservationType;

use App\Core\Database;
use App\Core\HttpException;
use App\Domain\User;
use App\Patterns\Strategy\ConflictCheck\RoomIsFree;
use App\Patterns\Strategy\ConflictCheck\SectionIsFree;
use App\Patterns\Strategy\ConflictCheck\TeacherIsFree;

/**
 * Shared rules for the two class-related types (make-up class, special class):
 * only the offering's teacher books them, and the ROOM, the TEACHER and the
 * SECTION must all be free (CLAUDE.md §4.6).
 */
abstract class ClassRelatedType extends ReservationType
{
    public function allowedFor(User $user): bool
    {
        return $user->hasRole('FACULTY') || $user->isAdmin();
    }

    public function validate(User $user, array $data): void
    {
        $this->requireField($data, 'offering_id', 'Pick the subject and section (offering) of this class.');
        $teacherId = Database::getInstance()->fetchValue('SELECT teacher_id FROM offerings WHERE id = ?', [$data['offering_id']]);
        if (!$user->isAdmin() && (int) $teacherId !== $user->id) {
            throw HttpException::forbidden('Only the teacher who claimed this offering can book a class for it.');
        }
    }

    public function checks(User $user): array
    {
        return [new RoomIsFree(), new TeacherIsFree(), new SectionIsFree()];
    }
}
