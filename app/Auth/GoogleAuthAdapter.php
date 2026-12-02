<?php

declare(strict_types=1);

namespace App\Auth;

use App\Core\Env;
use App\Core\HttpException;

/**
 * Google OAuth 2.0 / OpenID Connect, using plain cURL (no library).
 *
 * Flow:
 *  1. getAuthorizationUrl()  -> browser goes to Google's consent screen
 *  2. Google redirects back to GOOGLE_REDIRECT_URI with ?code=...&state=...
 *  3. fetchIdentity($code)   -> server-to-server: code -> access token -> userinfo
 *
 * Because step 3 is a direct HTTPS call from OUR server to Google, the
 * profile we get back is trustworthy (the browser cannot tamper with it).
 */
final class GoogleAuthAdapter implements IdentityProviderAdapter
{
    private const AUTH_URL     = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL    = 'https://oauth2.googleapis.com/token';
    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function __construct(
        private ?string $clientId = null,
        private ?string $clientSecret = null,
        private ?string $redirectUri = null,
    ) {
        $this->clientId ??= Env::get('GOOGLE_CLIENT_ID');
        $this->clientSecret ??= Env::get('GOOGLE_CLIENT_SECRET');
        $this->redirectUri ??= Env::get('GOOGLE_REDIRECT_URI');

        if (!$this->clientId || !$this->clientSecret || !$this->redirectUri) {
            throw new HttpException(500, 'Google login is not configured. Set GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET and GOOGLE_REDIRECT_URI in .env.');
        }
    }

    public function getAuthorizationUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id'     => $this->clientId,
            'redirect_uri'  => $this->redirectUri,
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            // "hd" only pre-selects school accounts on Google's screen.
            // It is NOT security — the server re-checks the domain in LoginService.
            'hd'            => Env::get('SCHOOL_EMAIL_DOMAIN'),
            'prompt'        => 'select_account',
        ]);
    }

    public function fetchIdentity(string $code): array
    {
        $token = $this->post(self::TOKEN_URL, [
            'code'          => $code,
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri'  => $this->redirectUri,
            'grant_type'    => 'authorization_code',
        ]);
        if (empty($token['access_token'])) {
            throw new HttpException(401, 'Google did not accept the login code. Please try again.');
        }

        $info = $this->get(self::USERINFO_URL, $token['access_token']);
        if (empty($info['sub']) || empty($info['email'])) {
            throw new HttpException(401, 'Google did not return an email address.');
        }

        return [
            'sub'            => (string) $info['sub'],
            'email'          => strtolower((string) $info['email']),
            'email_verified' => filter_var($info['email_verified'] ?? false, FILTER_VALIDATE_BOOL),
            'hd'             => $info['hd'] ?? null,
            'given_name'     => $info['given_name'] ?? null,
            'family_name'    => $info['family_name'] ?? null,
            'picture'        => $info['picture'] ?? null,
        ];
    }

    private function post(string $url, array $fields): array
    {
        return $this->request($url, [
            CURLOPT_POST       => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
    }

    private function get(string $url, string $accessToken): array
    {
        return $this->request($url, [CURLOPT_HTTPHEADER => ["Authorization: Bearer $accessToken"]]);
    }

    private function request(string $url, array $options): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, $options + [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true, // never turn off: it is what proves we're talking to Google
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new HttpException(502, 'Could not reach Google: ' . $error);
        }
        $data = json_decode((string) $body, true);
        return is_array($data) ? $data : [];
    }
}
