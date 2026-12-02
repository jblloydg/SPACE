<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Database;
use App\Domain\Roles\AdminRole;
use App\Domain\Roles\BatchAdviserRole;
use App\Domain\Roles\FacultyRole;
use App\Domain\Roles\MayorRole;
use App\Domain\Roles\ProgramHeadRole;
use App\Domain\Roles\Role;
use App\Domain\Roles\StudentRole;
use InvalidArgumentException;

/**
 * UserFactory — FACTORY METHOD PATTERN
 * -----------------------------------------------------------------
 * Problem:  the database only stores role CODES ("FACULTY", "MAYOR"...),
 *           but the program needs role OBJECTS with behaviour
 *           (permissions, dashboard). Without a factory, every place
 *           that loads a user would need its own if/else or switch.
 * Solution: one method — createRole() — owns the decision "which class
 *           do I instantiate for this code?". Callers ask for a role and
 *           get back the abstract type Role; they never write
 *           "new FacultyRole()" themselves.
 *
 * Benefits:
 *   - Adding a role = write one class + add one line to ROLE_CLASSES.
 *     No controller or service changes.
 *   - Code depends on the abstraction (Role), not on concrete classes.
 *
 * (This is the "parameterized factory method" variant described in the
 * Gang-of-Four book: one creator method that takes a parameter telling it
 * which product to make.)
 */
final class UserFactory
{
    /** Code -> concrete class. The only place that knows the concrete classes. */
    private const ROLE_CLASSES = [
        'STUDENT'       => StudentRole::class,
        'MAYOR'         => MayorRole::class,
        'FACULTY'       => FacultyRole::class,
        'BATCH_ADVISER' => BatchAdviserRole::class,
        'PROGRAM_HEAD'  => ProgramHeadRole::class,
        'ADMIN'         => AdminRole::class,
    ];

    /** THE FACTORY METHOD: role code in, Role object out. */
    public static function createRole(string $code): Role
    {
        $class = self::ROLE_CLASSES[$code] ?? null;
        if ($class === null) {
            throw new InvalidArgumentException("Unknown role code: $code");
        }
        return new $class();
    }

    /** @return string[] every valid role code */
    public static function roleCodes(): array
    {
        return array_keys(self::ROLE_CLASSES);
    }

    /** Builds a complete User (row + role objects + student profile) from the database. */
    public static function fromId(int $userId, ?string $activeRole = null): ?User
    {
        $db = Database::getInstance();
        $row = $db->fetch('SELECT * FROM users WHERE id = ?', [$userId]);
        if ($row === null) {
            return null;
        }

        $codes = $db->fetchAll(
            'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.id',
            [$userId]
        );
        $profile = $db->fetch(
            'SELECT sp.student_id, sp.year_level, sp.student_type, sp.pre_elective_id, pe.code AS pre_elective_code
               FROM student_profiles sp
               LEFT JOIN pre_electives pe ON pe.id = sp.pre_elective_id
              WHERE sp.user_id = ?',
            [$userId]
        );

        return self::make($row, array_column($codes, 'code'), $activeRole, $profile);
    }

    /** @param string[] $roleCodes */
    public static function make(array $row, array $roleCodes, ?string $activeRole = null, ?array $profile = null): User
    {
        $roles = [];
        foreach ($roleCodes as $code) {
            $roles[$code] = self::createRole($code); // <- factory method in use
        }
        return new User((int) $row['id'], $row['email'], $row, $roles, $activeRole, $profile);
    }
}
