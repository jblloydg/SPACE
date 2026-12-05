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
 * Review session: faculty, or the section's mayor (CLAUDE.md §3). Needs the
 * section; the room and the section must be free (and the teacher, if a teacher books).
 */
final class ReviewSession extends ReservationType
{
    public function code(): string
    {
        return 'REVIEW';
    }

    public function label(): string
    {
        return 'Review session';
    }

    public function allowedFor(User $user): bool
    {
        return $user->hasRole('FACULTY') || $user->hasRole('MAYOR') || $user->isAdmin();
    }

    public function validate(User $user, array $data): void
    {
        $this->requireField($data, 'section_id', 'Pick the section for this review session.');
        if (!$user->hasRole('FACULTY') && !$user->isAdmin()) {
            $mayor = Database::getInstance()->fetchValue('SELECT mayor_id FROM sections WHERE id = ?', [$data['section_id']]);
            if ((int) $mayor !== $user->id) {
                throw HttpException::forbidden('A mayor can only book review sessions for their own section.');
            }
        }
    }

    public function checks(User $user): array
    {
        return $user->hasRole('FACULTY') ? [new RoomIsFree(), new SectionIsFree(), new TeacherIsFree()] : [new RoomIsFree(), new SectionIsFree()];
    }
}
