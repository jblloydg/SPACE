<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Formats a person's name from its parts.
 *
 *   last="Dela Cruz", first="Juan Carlos", middle="Santos", suffix="Jr."
 *     lastFirst()  -> "Dela Cruz, Juan Carlos S., Jr."
 *     firstLast()  -> "Juan Carlos S. Dela Cruz Jr."
 *   no middle name:
 *     lastFirst()  -> "Dela Cruz, Juan Carlos"
 *
 * The one place to change if the program prefers another suffix position.
 */
final class NameFormatter
{
    /** "Santos" -> "S.", "de los Santos" -> "D." */
    public static function middleInitial(?string $middle): string
    {
        $middle = trim((string) $middle);
        return $middle === '' ? '' : mb_strtoupper(mb_substr($middle, 0, 1)) . '.';
    }

    public static function lastFirst(array $p): string
    {
        $last = trim((string) ($p['last_name'] ?? ''));
        $first = trim((string) ($p['first_name'] ?? ''));
        if ($last === '' && $first === '') {
            return (string) ($p['email'] ?? '');
        }
        $name = $last . ', ' . trim($first . ' ' . self::middleInitial($p['middle_name'] ?? null));
        $suffix = trim((string) ($p['suffix'] ?? ''));
        return $suffix === '' ? $name : "$name, $suffix";
    }

    public static function firstLast(array $p): string
    {
        $parts = [
            trim((string) ($p['first_name'] ?? '')),
            self::middleInitial($p['middle_name'] ?? null),
            trim((string) ($p['last_name'] ?? '')),
            trim((string) ($p['suffix'] ?? '')),
        ];
        $name = implode(' ', array_filter($parts, static fn ($x) => $x !== ''));
        return $name !== '' ? $name : (string) ($p['email'] ?? '');
    }

    /**
     * Cleans up a typed name: trims and collapses spaces. Capitalization is
     * only changed when the input is ALL CAPS or all lowercase
     * ("JUAN" / "juan" -> "Juan"); otherwise the user's own capitalization
     * (e.g. "dela Cruz", "McDonald") is kept.
     */
    public static function tidy(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = preg_replace('/\s+/u', ' ', trim($value));
        if ($value === '') {
            return null;
        }
        if ($value === mb_strtoupper($value) || $value === mb_strtolower($value)) {
            $value = mb_convert_case(mb_strtolower($value), MB_CASE_TITLE);
        }
        return $value;
    }
}
