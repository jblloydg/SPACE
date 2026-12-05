<?php

declare(strict_types=1);

namespace App\Core;

use App\Domain\User;
use App\Domain\UserFactory;
use App\Services\RememberMeService;

/**
 * Who is making this request? Reads the user ID from the session (or the
 * remember-me cookie) and builds the User object once per request.
 */
final class Auth
{
    private static ?User $user = null;
    private static bool $loaded = false;
    private static ?array $apiKey = null;   // set when the request came with a valid X-API-Key

    /** Used by ApiKeyMiddleware: this request acts as the key's user. */
    public static function actAs(User $user, array $apiKey): void
    {
        self::$user = $user;
        self::$apiKey = $apiKey;
        self::$loaded = true;
    }

    /** The API key row (with decoded scopes) if the request used one, else null. */
    public static function apiKey(): ?array
    {
        return self::$apiKey;
    }

    public static function user(): ?User
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $userId = Session::userId();

        // No session but a "remember me" cookie? Try to restore the login.
        if ($userId === null && Cookie::get(Cookie::REMEMBER) !== null) {
            $userId = RememberMeService::loginFromCookie();
        }
        if ($userId === null) {
            return null;
        }

        $user = UserFactory::fromId($userId, Session::activeRole());
        if ($user === null || $user->row['status'] !== 'ACTIVE' || $user->roles() === []) {
            Session::logout();
            return null;
        }
        return self::$user = $user;
    }

    public static function id(): ?int
    {
        return self::user()?->id;
    }

    /** Returns the user or stops with 401. */
    public static function require(): User
    {
        return self::user() ?? throw new HttpException(401, 'Please log in first.');
    }

    /** Stops with 403 unless the user has the permission. */
    public static function authorize(string $permission): User
    {
        $user = self::require();
        if (!$user->can($permission)) {
            throw HttpException::forbidden("Your role is not allowed to do this ($permission).");
        }
        return $user;
    }

    /** Call after changing roles/profile so the next user() call reloads from the DB. */
    public static function refresh(): void
    {
        self::$loaded = false;
        self::$user = null;
    }
}
