<?php

declare(strict_types=1);

namespace App\Adapters\Google;

use App\Adapters\AdapterException;
use App\Adapters\Http;
use App\Core\Env;

/**
 * OAuth access token for the Google service account (Calendar + Sheets), made
 * with a signed JWT (RS256, PHP's openssl) — no Google SDK needed. The key file
 * lives OUTSIDE the repo: GOOGLE_SERVICE_ACCOUNT_JSON_PATH. Tokens are cached in
 * storage/cache until a minute before they expire.
 */
final class ServiceAccountToken
{
    public static function get(string $scope): string
    {
        $cacheFile = __DIR__ . '/../../../storage/cache/google-token-' . md5($scope) . '.json';
        $cached = is_file($cacheFile) ? json_decode((string) file_get_contents($cacheFile), true) : null;
        if (is_array($cached) && ($cached['expires_at'] ?? 0) > time() + 60) {
            return $cached['access_token'];
        }

        $path = (string) Env::get('GOOGLE_SERVICE_ACCOUNT_JSON_PATH', '');
        $key = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new AdapterException('Google service account key not found (GOOGLE_SERVICE_ACCOUNT_JSON_PATH).');
        }
        $tokenUri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $now = time();
        $jwt = self::jwt(['alg' => 'RS256', 'typ' => 'JWT'], [
            'iss' => $key['client_email'], 'scope' => $scope, 'aud' => $tokenUri, 'iat' => $now, 'exp' => $now + 3600,
        ], $key['private_key']);

        [$status, $body] = Http::request('POST', $tokenUri, ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]));
        if ($status !== 200 || !is_array($body) || empty($body['access_token'])) {
            throw new AdapterException("Google refused the service account ($status): " . Http::errorText($body));
        }
        @file_put_contents($cacheFile, json_encode(['access_token' => $body['access_token'], 'expires_at' => $now + (int) ($body['expires_in'] ?? 3600)]), LOCK_EX);
        return $body['access_token'];
    }

    private static function jwt(array $header, array $claims, string $privateKey): string
    {
        $b64 = static fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $input = $b64(json_encode($header)) . '.' . $b64(json_encode($claims));
        if (!openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new AdapterException('Could not sign the Google token request (bad private key).');
        }
        return $input . '.' . $b64($signature);
    }
}
