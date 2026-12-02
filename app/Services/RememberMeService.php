<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Cookie;
use App\Core\Database;
use App\Core\Env;
use App\Core\Session;
use App\Domain\UserFactory;

/**
 * "Remember me" — keeps a user logged in after the browser is closed.
 * -----------------------------------------------------------------
 * Selector/validator pattern:
 *   SETTING:   create selector (public) + validator (secret).
 *              Browser cookie gets "selector:validator".
 *              Database gets selector + SHA-256(validator)  -> remember_tokens
 *   RETRIEVING: read cookie, look up the row by selector, hash the validator
 *              from the cookie and compare with hash_equals().
 *   ROTATING:  after every successful use the old token is deleted and a new
 *              one issued, so a stolen cookie stops working quickly.
 *   THEFT:     selector found but validator wrong => someone is guessing or
 *              replaying an old cookie => delete ALL of that user's tokens.
 */
final class RememberMeService
{
    public static function issue(int $userId): void
    {
        $selector = bin2hex(random_bytes(12));  // 24 hex chars
        $validator = bin2hex(random_bytes(32)); // 64 hex chars, never stored in plain text
        $days = Env::int('REMEMBER_ME_DAYS', 30);

        Database::getInstance()->insert(
            'INSERT INTO remember_tokens (user_id, selector, token_hash, user_agent, ip_address, expires_at)
             VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY))',
            [
                $userId,
                $selector,
                hash('sha256', $validator),
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
                $_SERVER['REMOTE_ADDR'] ?? null,
                $days,
            ]
        );

        Cookie::set(Cookie::REMEMBER, $selector . ':' . $validator, $days, httpOnly: true, sameSite: 'Lax');
    }

    /** Validates the cookie and logs the user in. Returns the user ID or null. */
    public static function loginFromCookie(): ?int
    {
        $cookie = Cookie::get(Cookie::REMEMBER);
        if ($cookie === null || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
            Cookie::delete(Cookie::REMEMBER);
            return null;
        }
        [, $selector, $validator] = $m;

        $db = Database::getInstance();
        $row = $db->fetch('SELECT * FROM remember_tokens WHERE selector = ? AND expires_at > NOW()', [$selector]);

        if ($row === null) {
            Cookie::delete(Cookie::REMEMBER);
            return null;
        }
        if (!hash_equals($row['token_hash'], hash('sha256', $validator))) {
            // Possible theft: invalidate every remembered login of this user.
            $db->execute('DELETE FROM remember_tokens WHERE user_id = ?', [$row['user_id']]);
            Cookie::delete(Cookie::REMEMBER);
            return null;
        }

        $userId = (int) $row['user_id'];
        $user = UserFactory::fromId($userId);
        if ($user === null || $user->row['status'] !== 'ACTIVE' || $user->roles() === []) {
            Cookie::delete(Cookie::REMEMBER);
            return null;
        }

        // Rotate: one-time use.
        $db->execute('DELETE FROM remember_tokens WHERE id = ?', [$row['id']]);
        self::issue($userId);

        Session::login($userId, $user->activeRole()->code());
        return $userId;
    }

    /** On logout: delete this browser's token row and cookie. */
    public static function forget(): void
    {
        $cookie = Cookie::get(Cookie::REMEMBER);
        if ($cookie !== null && str_contains($cookie, ':')) {
            $selector = explode(':', $cookie, 2)[0];
            Database::getInstance()->execute('DELETE FROM remember_tokens WHERE selector = ?', [$selector]);
        }
        Cookie::delete(Cookie::REMEMBER);
    }

    /** Housekeeping, e.g. from a daily cron: php -r "...RememberMeService::purgeExpired();" */
    public static function purgeExpired(): int
    {
        return Database::getInstance()->execute('DELETE FROM remember_tokens WHERE expires_at <= NOW()');
    }
}
