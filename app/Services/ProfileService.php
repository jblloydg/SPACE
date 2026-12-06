<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Domain\User;

/**
 * Profile: Last / First / Middle name, suffix, "no middle name" option,
 * and (for students) Student ID, year level and pre-elective.
 */
final class ProfileService
{
    public const SUFFIXES = ['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];

    /** Letters (any language, incl. ñ), spaces, dot, apostrophe, hyphen. */
    private const NAME_REGEX = "/^\\p{L}[\\p{L}\\s.'-]*$/u";

    public static function nameRules(): array
    {
        return [
            'last_name'      => ['required', 'string', 'max:100', 'regex:' . self::NAME_REGEX],
            'first_name'     => ['required', 'string', 'max:100', 'regex:' . self::NAME_REGEX],
            'no_middle_name' => ['required', 'bool'],
            'middle_name'    => ['nullable', 'string', 'max:100', 'regex:' . self::NAME_REGEX],
            'suffix'         => ['nullable', 'in:' . implode(',', self::SUFFIXES)],
        ];
    }

    public static function studentRules(): array
    {
        return [
            'student_id'      => ['required', 'string', 'max:30'],
            'year_level'      => ['required', 'int', 'between:1,4'],
            'pre_elective_id' => ['nullable', 'int', 'exists:pre_electives,id'],
        ];
    }

    /** Validates the name part and applies the middle-name rule. */
    public static function validateNames(array $input): array
    {
        $data = Validator::validate($input, self::nameRules());
        foreach (['last_name', 'first_name', 'middle_name'] as $f) {
            $data[$f] = NameFormatter::tidy($data[$f] ?? null);
        }
        if ($data['no_middle_name']) {
            $data['middle_name'] = null; // ticked "no middle name" -> ignore anything typed
        } elseif ($data['middle_name'] === null) {
            throw new ValidationException(['middle_name' => ['Enter your middle name or tick "I have no middle name".']]);
        }
        $data['suffix'] ??= null;
        return $data;
    }

    /** Validates the student part: unique ID in the admin-configured format, pre-elective rule. */
    public static function validateStudent(array $input, int $userId): array
    {
        $data = Validator::validate($input, self::studentRules());
        $data['student_id'] = strtoupper($data['student_id']);

        if (!SettingsService::studentIdMatches($data['student_id'])) {
            $example = SettingsService::get('student_id_example', '');
            throw new ValidationException(['student_id' => ["Student ID format is invalid. Example: $example"]]);
        }
        $takenBy = Database::getInstance()->fetchValue(
            'SELECT user_id FROM student_profiles WHERE student_id = ? AND user_id <> ?',
            [$data['student_id'], $userId]
        );
        if ($takenBy) {
            throw new ValidationException(['student_id' => ['This Student ID is already registered to another account.']]);
        }
        if ($data['year_level'] >= 3 && empty($data['pre_elective_id'])) {
            throw new ValidationException(['pre_elective_id' => ['3rd and 4th year students must choose a pre-elective.']]);
        }
        if ($data['year_level'] <= 2) {
            $data['pre_elective_id'] = null;
        }
        return $data;
    }

    /** Saves everything in one transaction. Returns the formatted names. */
    public static function save(User $user, array $input): array
    {
        $names = self::validateNames($input);
        $student = $user->hasRole('STUDENT') || $user->hasRole('MAYOR')
            ? self::validateStudent($input, $user->id)
            : null;

        Database::getInstance()->transaction(function (Database $db) use ($user, $names, $student) {
            $db->execute(
                'UPDATE users SET last_name = ?, first_name = ?, middle_name = ?, no_middle_name = ?, suffix = ?,
                                  profile_completed_at = COALESCE(profile_completed_at, NOW())
                  WHERE id = ?',
                [$names['last_name'], $names['first_name'], $names['middle_name'], (int) $names['no_middle_name'], $names['suffix'], $user->id]
            );
            if ($student !== null) {
                $db->execute(
                    'INSERT INTO student_profiles (user_id, student_id, year_level, pre_elective_id)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE student_id = VALUES(student_id), year_level = VALUES(year_level),
                                             pre_elective_id = VALUES(pre_elective_id)',
                    [$user->id, $student['student_id'], $student['year_level'], $student['pre_elective_id']]
                );
            }
        });

        return [
            'name_last_first' => NameFormatter::lastFirst($names),
            'name_first_last' => NameFormatter::firstLast($names),
        ];
    }
}
