<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Domain\User;

/**
 * Ownership checks ("is this user the adviser/teacher/mayor of THIS thing?").
 * Role permissions answer "can this kind of user do X";
 * these methods answer "for this specific record".
 */
final class Scope
{
    public static function isAdviserOf(User $user, array $section): bool
    {
        return $user->hasRole('BATCH_ADVISER') && (int) ($section['adviser_id'] ?? 0) === $user->id;
    }

    public static function isMayorOf(User $user, array $section): bool
    {
        return $user->hasRole('MAYOR') && (int) ($section['mayor_id'] ?? 0) === $user->id;
    }

    public static function isTeacherOf(User $user, array $offering): bool
    {
        return $user->hasRole('FACULTY') && (int) ($offering['teacher_id'] ?? 0) === $user->id;
    }

    /** Teaches at least one offering of the section. */
    public static function teachesInSection(User $user, int $sectionId): bool
    {
        return $user->hasRole('FACULTY') && (bool) Database::getInstance()->fetchValue(
            'SELECT 1 FROM offerings WHERE section_id = ? AND teacher_id = ? LIMIT 1',
            [$sectionId, $user->id]
        );
    }

    /** Admins and program heads oversee everything. */
    public static function oversees(User $user): bool
    {
        return $user->isAdmin() || $user->hasRole('PROGRAM_HEAD');
    }

    /** May manage this section (edit it, attach subjects, add slots). */
    public static function canManageSection(User $user, array $section): bool
    {
        return self::oversees($user) || self::isAdviserOf($user, $section);
    }
}
