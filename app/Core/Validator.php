<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Server-side input validation.
 * -----------------------------------------------------------------
 * Browser checks (required, maxlength, type="email") are only for
 * convenience — anyone can bypass them with Postman or DevTools.
 * The server must check EVERYTHING again; this class does that.
 *
 *   $data = Validator::validate($request->all(), [
 *       'code'       => 'required|string|max:20',
 *       'year_level' => 'required|int|between:1,4',
 *       'term_id'    => 'required|int|exists:terms,id',
 *       'semester'   => 'required|in:FIRST,SECOND,SUMMER',
 *       'middle'     => 'nullable|string|max:100',
 *   ]);
 *
 * Returns ONLY the fields listed in the rules (extra input is dropped —
 * protects against "mass assignment"), trimmed and type-cast.
 * Throws ValidationException (HTTP 422) with all errors at once.
 *
 * $partial = true is for PUT/PATCH updates: fields that were not sent are
 * skipped, fields that were sent are fully validated.
 *
 * Rules: required, nullable, string, int, numeric, bool, email, date (Y-m-d),
 * time (H:i or H:i:s), array, in:a,b, min:n, max:n, between:a,b,
 * regex:/pattern/, exists:table,column, unique:table,column[,ignoreId]
 * (Use an array of rules instead of a "|" string if a regex contains "|".)
 */
final class Validator
{
    public static function validate(array $input, array $rules, bool $partial = false): array
    {
        $errors = [];
        $clean = [];

        foreach ($rules as $field => $ruleSet) {
            $ruleList = is_array($ruleSet) ? $ruleSet : explode('|', $ruleSet);
            $present = array_key_exists($field, $input);

            if ($partial && !$present) {
                continue;
            }

            $value = $input[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $isEmpty = $value === null || $value === '' || $value === [];

            if ($isEmpty) {
                if (in_array('required', $ruleList, true)) {
                    $errors[$field][] = 'This field is required.';
                } elseif ($present && in_array('nullable', $ruleList, true)) {
                    $clean[$field] = null;
                }
                continue;
            }

            // A list or object where one value is expected (e.g. "date": ["x"]) is
            // refused here, so no rule below ever turns an array into a string.
            if (is_array($value) && !in_array('array', $ruleList, true)) {
                $errors[$field][] = 'Must be a single value, not a list.';
                continue;
            }

            foreach ($ruleList as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = self::check($name, $arg, $value);
                if ($error !== null) {
                    $errors[$field][] = $error;
                    break; // one message per field is enough
                }
                $value = self::cast($name, $value);
            }
            $clean[$field] = $value;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    /** Returns an error message, or null if the rule passes. */
    private static function check(string $rule, ?string $arg, mixed $value): ?string
    {
        switch ($rule) {
            case 'required':
            case 'nullable':
                return null;
            case 'string':
                return is_string($value) ? null : 'Must be text.';
            case 'int':
                return (is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value))) ? null : 'Must be a whole number.';
            case 'numeric':
                return is_numeric($value) ? null : 'Must be a number.';
            case 'bool':
                return in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true) ? null : 'Must be true or false.';
            case 'array':
                return is_array($value) ? null : 'Must be a list.';
            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Must be a valid email address.';
            case 'date':
                return self::isDate((string) $value) ? null : 'Must be a date in YYYY-MM-DD format.';
            case 'time':
                return self::isTime((string) $value) ? null : 'Must be a time in HH:MM format (24-hour).';
            case 'grid': // 15-minute scheduling grid (App\Services\TimeGrid)
                return \App\Services\TimeGrid::isOnGrid((string) $value) ? null : \App\Services\TimeGrid::message();
            case 'url':
                return (filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https://#i', (string) $value)) ? null : 'Must be a full https:// link.';
            case 'in':
                return in_array((string) $value, explode(',', (string) $arg), true) ? null : 'Must be one of: ' . str_replace(',', ', ', (string) $arg) . '.';
            case 'min':
                return self::size($value) >= (float) $arg ? null : (is_string($value) ? "Must be at least $arg characters." : "Must be at least $arg.");
            case 'max':
                return self::size($value) <= (float) $arg ? null : (is_string($value) ? "Must not exceed $arg characters." : "Must not be greater than $arg.");
            case 'between':
                [$lo, $hi] = explode(',', (string) $arg);
                return (is_numeric($value) && $value >= $lo && $value <= $hi) ? null : "Must be between $lo and $hi.";
            case 'regex':
                return preg_match((string) $arg, (string) $value) === 1 ? null : 'Has an invalid format.';
            case 'exists':
                return self::exists((string) $arg, $value) ? null : 'The selected value does not exist.';
            case 'unique':
                return self::unique((string) $arg, $value) ? null : 'This value is already taken.';
            default:
                throw new \LogicException("Unknown validation rule: $rule");
        }
    }

    private static function cast(string $rule, mixed $value): mixed
    {
        return match ($rule) {
            'int'     => (int) $value,
            'numeric' => $value + 0,
            'bool'    => in_array($value, [true, 1, '1', 'true'], true),
            'time'    => self::normalizeTime((string) $value),
            default => $value,
        };
    }

    /**
     * Strings are measured by length, numbers by value, lists by count.
     * (Put "int"/"numeric" BEFORE "min"/"max" so the value is cast first.)
     */
    private static function size(mixed $value): float
    {
        return match (true) {
            is_string($value) => mb_strlen($value),
            is_array($value)  => count($value),
            default           => (float) $value,
        };
    }

    public static function isDate(string $value): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }

    public static function isTime(string $value): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value) === 1;
    }

    /** "8:00" / "08:00" / "08:00:00" -> "08:00:00" (MySQL TIME). */
    public static function normalizeTime(string $value): string
    {
        return strlen($value) === 5 ? $value . ':00' : $value;
    }

    /**
     * Table/column names cannot be bound as ? parameters, so they are checked
     * against a strict pattern. They come from our own rule strings, never
     * from user input.
     */
    private static function identifier(string $name): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
            throw new \LogicException("Invalid identifier in validation rule: $name");
        }
        return $name;
    }

    private static function exists(string $arg, mixed $value): bool
    {
        [$table, $column] = array_map([self::class, 'identifier'], explode(',', $arg));
        return (bool) Database::getInstance()->fetchValue("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1", [$value]);
    }

    private static function unique(string $arg, mixed $value): bool
    {
        $parts = explode(',', $arg);
        $table = self::identifier($parts[0]);
        $column = self::identifier($parts[1]);
        $sql = "SELECT 1 FROM `$table` WHERE `$column` = ?";
        $params = [$value];
        if (isset($parts[2]) && $parts[2] !== '') {
            $sql .= ' AND id <> ?';
            $params[] = (int) $parts[2];
        }
        return !Database::getInstance()->fetchValue($sql . ' LIMIT 1', $params);
    }
}
