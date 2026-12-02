<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session helper — server-side state for ONE logged-in browser.
 * -----------------------------------------------------------------
 * How a PHP session works:
 *   - session_start() gives the browser a random ID in a cookie (SPACESESSID).
 *   - The DATA ($_SESSION) stays on the server; the browser only holds the ID.
 *   - On the next request the browser sends the ID back and PHP reloads the data.
 *
 * What SPACE keeps in the session:
 *   user_id / active_role  -> login state                 (login(), userId(), activeRole())
 *   _flash                 -> one-time messages            (flash(), getFlash())
 *   _form_progress         -> half-finished multi-step forms (saveFormProgress(), ...)
 *   _csrf_token            -> anti-CSRF token               (see Csrf)
 *   _last_activity         -> idle timeout
 */
final class Session
{
    private const USER_ID       = 'user_id';
    private const ACTIVE_ROLE   = 'active_role';
    private const FLASH         = '_flash';
    private const FORM_PROGRESS = '_form_progress';
    private const LAST_ACTIVITY = '_last_activity';

    /** Starts the session with hardened cookie settings. Call once per request. */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }

        ini_set('session.use_strict_mode', '1');  // reject session IDs the server never issued
        ini_set('session.use_only_cookies', '1'); // never accept the ID from the URL
        session_name(Env::get('SESSION_NAME', 'SPACESESSID'));
        session_set_cookie_params([
            'lifetime' => 0,                    // until the browser closes
            'path'     => '/',
            'secure'   => Request::isHttps(),   // HTTPS-only when the site runs on HTTPS
            'httponly' => true,                 // JavaScript cannot read the session ID (stops XSS theft)
            'samesite' => 'Lax',                // not sent on cross-site POSTs (CSRF defence). Lax, not
                                                // Strict, so the cookie survives the redirect back from Google.
        ]);
        session_start();
        self::enforceIdleTimeout();
    }

    /** Logs the user out after N minutes without any request. */
    private static function enforceIdleTimeout(): void
    {
        $limit = Env::int('SESSION_IDLE_MINUTES', 30) * 60;
        $last = $_SESSION[self::LAST_ACTIVITY] ?? null;
        if ($last !== null && (time() - $last) > $limit && isset($_SESSION[self::USER_ID])) {
            self::logout();
            self::start();
            self::flash('info', 'You were logged out after being inactive.');
        }
        $_SESSION[self::LAST_ACTIVITY] = time();
    }

    // ------------------------------------------------------------------
    // Generic SET / GET
    // ------------------------------------------------------------------
    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    // ------------------------------------------------------------------
    // Login state
    // ------------------------------------------------------------------

    /**
     * Stores the logged-in user. session_regenerate_id(true) gives the browser
     * a brand-new session ID and deletes the old one — this defeats
     * "session fixation" (an attacker planting a known ID before login).
     */
    public static function login(int $userId, string $activeRole): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::USER_ID]     = $userId;
        $_SESSION[self::ACTIVE_ROLE] = $activeRole;
        $_SESSION['logged_in_at']    = time();
        Csrf::regenerate(); // new login -> new CSRF token
    }

    public static function userId(): ?int
    {
        return isset($_SESSION[self::USER_ID]) ? (int) $_SESSION[self::USER_ID] : null;
    }

    public static function isLoggedIn(): bool
    {
        return self::userId() !== null;
    }

    public static function activeRole(): ?string
    {
        return $_SESSION[self::ACTIVE_ROLE] ?? null;
    }

    public static function setActiveRole(string $role): void
    {
        $_SESSION[self::ACTIVE_ROLE] = $role;
    }

    /** Destroys the session data AND expires the session cookie. */
    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $params['path'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
            session_destroy();
        }
    }

    // ------------------------------------------------------------------
    // Flash messages: shown once on the next page, then deleted.
    // ------------------------------------------------------------------
    public static function flash(string $type, string $message): void
    {
        $_SESSION[self::FLASH][$type][] = $message;
    }

    /** Returns and CLEARS all flash messages: ['success' => [...], 'error' => [...]] */
    public static function getFlash(): array
    {
        $messages = $_SESSION[self::FLASH] ?? [];
        unset($_SESSION[self::FLASH]);
        return $messages;
    }

    // ------------------------------------------------------------------
    // Form progress: remember what the user typed in step 1 of a
    // multi-step form (e.g. profile setup) while they fill in step 2.
    // ------------------------------------------------------------------
    public static function saveFormProgress(string $form, int $step, array $data): void
    {
        $existing = $_SESSION[self::FORM_PROGRESS][$form]['data'] ?? [];
        $_SESSION[self::FORM_PROGRESS][$form] = [
            'step'     => $step,
            'data'     => array_merge($existing, $data),
            'saved_at' => time(),
        ];
    }

    /** ['step' => int, 'data' => array, 'saved_at' => int] or null */
    public static function getFormProgress(string $form): ?array
    {
        return $_SESSION[self::FORM_PROGRESS][$form] ?? null;
    }

    public static function clearFormProgress(string $form): void
    {
        unset($_SESSION[self::FORM_PROGRESS][$form]);
        if (empty($_SESSION[self::FORM_PROGRESS])) {
            unset($_SESSION[self::FORM_PROGRESS]);
        }
    }
}
