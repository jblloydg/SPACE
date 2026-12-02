<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\IdentityProviderAdapter;
use App\Core\Database;
use App\Core\Env;
use App\Core\HttpException;
use App\Core\Session;
use App\Domain\User;
use App\Domain\UserFactory;

/**
 * Login with Google:
 *   1. begin()           remember a random "state" in the session, return Google's URL
 *   2. handleCallback()  check state, ask the adapter for the verified identity
 *   3. loginWithIdentity()
 *        - enforce the school email domain ON THE SERVER
 *        - find the user (by Google ID, then by pre-registered email) or create one
 *        - start the session (Session::login regenerates the session ID)
 *        - optionally issue a remember-me cookie
 */
final class LoginService
{
    private const STATE_KEY = 'oauth_state';
    private const REMEMBER_KEY = 'oauth_remember';

    public function __construct(private ?IdentityProviderAdapter $provider = null)
    {
    }

    public function begin(bool $remember): string
    {
        $state = bin2hex(random_bytes(16));
        Session::set(self::STATE_KEY, $state);
        Session::set(self::REMEMBER_KEY, $remember);
        return $this->provider->getAuthorizationUrl($state);
    }

    public function handleCallback(?string $code, ?string $state): User
    {
        $expected = Session::get(self::STATE_KEY);
        $remember = (bool) Session::get(self::REMEMBER_KEY, false);
        Session::remove(self::STATE_KEY);
        Session::remove(self::REMEMBER_KEY);

        // "state" proves this callback answers a login WE started (OAuth CSRF defence).
        if (!is_string($expected) || !is_string($state) || !hash_equals($expected, $state)) {
            throw new HttpException(400, 'Login session expired or was tampered with. Please try again.');
        }
        if ($code === null || $code === '') {
            throw new HttpException(400, 'Google login was cancelled.');
        }

        return $this->loginWithIdentity($this->provider->fetchIdentity($code), $remember);
    }

    /** Server-side domain rule. Never rely on the "hd" hint sent to Google. */
    public static function assertSchoolAccount(array $identity): void
    {
        $domain = strtolower((string) Env::get('SCHOOL_EMAIL_DOMAIN', ''));
        $email = strtolower($identity['email'] ?? '');

        if ($domain === '') {
            throw new HttpException(500, 'SCHOOL_EMAIL_DOMAIN is not configured.');
        }
        if (empty($identity['email_verified'])) {
            throw new HttpException(403, 'Your Google email address is not verified.');
        }
        // Must END with "@domain" (so "x@school.edu.ph.evil.com" fails).
        if (!str_ends_with($email, '@' . $domain)) {
            throw new HttpException(403, "Only @$domain accounts can sign in.");
        }
        // Google Workspace accounts carry hd = the school's domain.
        if (array_key_exists('hd', $identity) && strtolower((string) $identity['hd']) !== $domain) {
            throw new HttpException(403, "Only accounts managed by $domain can sign in.");
        }
    }

    public function loginWithIdentity(array $identity, bool $remember = false): User
    {
        self::assertSchoolAccount($identity);
        $db = Database::getInstance();

        $userId = $db->transaction(function (Database $db) use ($identity): int {
            // 1) Returning user: match by Google's permanent account ID.
            $row = $db->fetch('SELECT * FROM users WHERE google_sub = ? FOR UPDATE', [$identity['sub']]);

            // 2) Pre-registered by an admin (faculty, advisers): match by email, then link the Google ID.
            if ($row === null) {
                $row = $db->fetch('SELECT * FROM users WHERE email = ? FOR UPDATE', [$identity['email']]);
                if ($row !== null && $row['google_sub'] !== null && $row['google_sub'] !== $identity['sub']) {
                    throw new HttpException(409, 'This email is linked to a different Google account. Contact the admin.');
                }
            }

            // 3) Brand-new user: create the account with the default role.
            if ($row === null) {
                $id = $db->insert(
                    'INSERT INTO users (google_sub, email, first_name, last_name, avatar_url, last_login_at)
                     VALUES (?, ?, ?, ?, ?, NOW())',
                    [
                        $identity['sub'],
                        $identity['email'],
                        NameFormatter::tidy($identity['given_name'] ?? null),
                        NameFormatter::tidy($identity['family_name'] ?? null),
                        $identity['picture'] ?? null,
                    ]
                );
                $defaultRole = SettingsService::get('default_signup_role', 'STUDENT');
                if ($defaultRole !== null && $defaultRole !== '') {
                    $db->run('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE code = ?', [$id, $defaultRole]);
                }
                AuditLogger::log(AuditLogger::CREATE, 'user', $id, ['via' => 'google_login'], $id);
                return $id;
            }

            if ($row['status'] !== 'ACTIVE') {
                throw new HttpException(403, 'Your account is disabled. Contact the admin.');
            }
            $db->execute(
                'UPDATE users SET google_sub = ?, email = ?, avatar_url = COALESCE(?, avatar_url), last_login_at = NOW() WHERE id = ?',
                [$identity['sub'], $identity['email'], $identity['picture'] ?? null, $row['id']]
            );
            return (int) $row['id'];
        });

        $user = UserFactory::fromId($userId);
        if ($user->roles() === []) {
            throw new HttpException(403, 'Your account has no role yet. Please ask the admin to assign one.');
        }

        Session::login($user->id, $user->activeRole()->code()); // regenerates the session ID
        if ($remember) {
            RememberMeService::issue($user->id);
        }
        AuditLogger::log(AuditLogger::LOGIN, 'user', $user->id, ['remember' => $remember], $user->id);

        return $user;
    }
}
