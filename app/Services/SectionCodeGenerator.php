<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;

/**
 * Section code rules:
 *   1st / 2nd year : "IT" + year + letter                -> IT1X, IT2Z
 *   3rd / 4th year : "IT" + pre-elective + year + letter -> ITBAN3X, ITMMD4Y
 * The generated code is only a suggestion — advisers may edit it,
 * as long as it stays unique within the term.
 */
final class SectionCodeGenerator
{
    public static function generate(int $yearLevel, ?string $preElectiveCode, string $letter): string
    {
        $letter = strtoupper($letter);
        if ($yearLevel <= 2) {
            return "IT{$yearLevel}{$letter}";
        }
        return 'IT' . strtoupper((string) $preElectiveCode) . "{$yearLevel}{$letter}";
    }

    /** Checks the year / pre-elective combination (mirrors the DB CHECK constraint). */
    public static function assertValidCombination(int $yearLevel, ?int $preElectiveId): void
    {
        if ($yearLevel <= 2 && $preElectiveId !== null) {
            throw new ValidationException(['pre_elective_id' => ['1st and 2nd year sections have no pre-elective.']]);
        }
        if ($yearLevel >= 3 && $preElectiveId === null) {
            throw new ValidationException(['pre_elective_id' => ['Pick the pre-elective for 3rd and 4th year sections.']]);
        }
    }

    public static function preElectiveCode(?int $preElectiveId): ?string
    {
        if ($preElectiveId === null) {
            return null;
        }
        return Database::getInstance()->fetchValue('SELECT code FROM pre_electives WHERE id = ?', [$preElectiveId]);
    }

    public static function assertUniqueInTerm(string $code, int $termId, ?int $ignoreSectionId = null): void
    {
        $exists = Database::getInstance()->fetchValue(
            'SELECT 1 FROM sections WHERE term_id = ? AND code = ? AND id <> ?',
            [$termId, $code, $ignoreSectionId ?? 0]
        );
        if ($exists) {
            throw new ValidationException(['code' => ["Section code $code already exists in this term."]]);
        }
    }
}
