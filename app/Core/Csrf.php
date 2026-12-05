<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CSRF (Cross-Site Request Forgery) protection.
 * -----------------------------------------------------------------
 * The attack: a malicious site makes your browser submit a form to SPACE.
 * The browser attaches your session cookie, so SPACE thinks YOU did it.
 *
 * The defence ("synchronizer token"):
 *   1. Store a random secret token in the session.
 *   2. Put it in every form (hidden field) or send it as the X-CSRF-Token
 *      header from JavaScript.
 *   3. On every POST/PUT/PATCH/DELETE, compare the sent token with the
 *      session copy. The other site cannot read our pages, so it cannot
 *      know the token.
 */
final class Csrf
{
    private const KEY = '_csrf_token';
    public const FIELD = '_csrf';
    public const HEADER = 'X-CSRF-Token';

    /** Returns the current token, creating one if needed. */
    public static function token(): string
    {
        $token = Session::get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32)); // 256 bits from a cryptographically secure source
            Session::set(self::KEY, $token);
        }
        return $token;
    }

    public static function regenerate(): string
    {
        Session::remove(self::KEY);
        return self::token();
    }

    /** For HTML forms: <?= Csrf::field() ?> */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . htmlspecialchars(self::token(), ENT_QUOTES) . '">';
    }

    /** Throws 419-style 403 if the token is missing or wrong. */
    public static function verify(Request $request): void
    {
        $sent = $request->header(self::HEADER) ?? $request->input(self::FIELD);
        $expected = Session::get(self::KEY);

        // hash_equals compares in constant time, so response timing
        // reveals nothing about how many characters were right.
        if (!is_string($sent) || !is_string($expected) || !hash_equals($expected, $sent)) {
            throw new HttpException(403, 'Invalid or missing CSRF token. Refresh the page and try again.', [], 'CSRF_INVALID');
        }
    }
}
