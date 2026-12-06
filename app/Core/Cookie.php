<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Cookie helper — small pieces of state stored IN THE BROWSER.
 * -----------------------------------------------------------------
 * Session vs cookie:
 *   session -> data on the server, browser only holds a random ID; ends at logout
 *   cookie  -> data in the browser itself; survives logout/closing the browser
 *              (until it expires). The user can read and edit it, so we never
 *              trust it blindly — every value is validated when READ.
 *
 * What SPACE keeps in cookies:
 *   space_remember    "Remember me" token (selector:validator; hash in remember_tokens)
 *   space_theme       light | dark | system
 *   space_view        week | day | list  (preferred schedule view)
 *   space_rooms_seen  last 5 viewed room IDs, JSON
 *
 * Flags used on every cookie:
 *   HttpOnly  JavaScript cannot read it (protects against XSS stealing it)
 *   SameSite  Lax: not sent with cross-site POST requests (CSRF defence)
 *   Secure    sent only over HTTPS (turned on automatically when on HTTPS)
 */
final class Cookie
{
    public const REMEMBER   = 'space_remember';
    public const THEME      = 'space_theme';
    public const VIEW       = 'space_view';
    public const ROOMS_SEEN = 'space_rooms_seen';

    private const THEMES = ['light', 'dark', 'system'];
    private const VIEWS  = ['week', 'day', 'list'];
    private const MAX_ROOMS = 5;

    // ------------------------------------------------------------------
    // SETTING, RETRIEVING and DELETING
    // ------------------------------------------------------------------

    /** SETTING: sends a Set-Cookie header to the browser. */
    public static function set(string $name, string $value, int $days, bool $httpOnly = true, string $sameSite = 'Lax'): void
    {
        setcookie($name, $value, [
            'expires'  => time() + $days * 86400,
            'path'     => '/',
            'secure'   => Request::isHttps(),
            'httponly' => $httpOnly,
            'samesite' => $sameSite,
        ]);
        $_COOKIE[$name] = $value; // so the value is readable during this same request too
    }

    /** RETRIEVING: the browser sends cookies back on every request in $_COOKIE. */
    public static function get(string $name, ?string $default = null): ?string
    {
        $value = $_COOKIE[$name] ?? null;
        return is_string($value) ? $value : $default;
    }

    /** DELETING: overwrite with an expiry date in the past. */
    public static function delete(string $name): void
    {
        setcookie($name, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[$name]);
    }

    // ------------------------------------------------------------------
    // Theme
    // ------------------------------------------------------------------
    public static function setTheme(string $theme): void
    {
        if (!in_array($theme, self::THEMES, true)) {
            throw new ValidationException(['theme' => ['Theme must be one of: ' . implode(', ', self::THEMES)]]);
        }
        self::set(self::THEME, $theme, 365);
    }

    /** Validated on read: an edited cookie like "<script>" falls back to "system". */
    public static function getTheme(): string
    {
        $theme = self::get(self::THEME, 'system');
        return in_array($theme, self::THEMES, true) ? $theme : 'system';
    }

    // ------------------------------------------------------------------
    // Preferred schedule view
    // ------------------------------------------------------------------
    public static function setPreferredView(string $view): void
    {
        if (!in_array($view, self::VIEWS, true)) {
            throw new ValidationException(['view' => ['View must be one of: ' . implode(', ', self::VIEWS)]]);
        }
        self::set(self::VIEW, $view, 365);
    }

    public static function getPreferredView(): string
    {
        $view = self::get(self::VIEW, 'week');
        return in_array($view, self::VIEWS, true) ? $view : 'week';
    }

    // ------------------------------------------------------------------
    // Last-viewed rooms (most recent first, max 5)
    // ------------------------------------------------------------------
    public static function pushLastViewedRoom(int $roomId): array
    {
        $rooms = array_values(array_diff(self::getLastViewedRooms(), [$roomId])); // remove if already there
        array_unshift($rooms, $roomId);                                          // put at the front
        $rooms = array_slice($rooms, 0, self::MAX_ROOMS);                         // keep 5
        self::set(self::ROOMS_SEEN, json_encode($rooms), 30);
        return $rooms;
    }

    /** @return int[] Only positive integers survive, whatever the browser sent. */
    public static function getLastViewedRooms(): array
    {
        $decoded = json_decode(self::get(self::ROOMS_SEEN, '[]') ?? '[]', true);
        if (!is_array($decoded)) {
            return [];
        }
        $ids = array_filter($decoded, static fn ($id) => is_int($id) && $id > 0);
        return array_slice(array_values(array_unique($ids)), 0, self::MAX_ROOMS);
    }
}
