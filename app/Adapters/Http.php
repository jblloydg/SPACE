<?php

declare(strict_types=1);

namespace App\Adapters;

/**
 * Tiny JSON-over-HTTPS client (curl) shared by the real adapters, so no SDK is
 * needed. Returns [status, decoded JSON body or raw string].
 */
final class Http
{
    public static function request(string $method, string $url, array $headers = [], array|string|null $body = null, int $timeout = 10): array
    {
        $ch = curl_init($url);
        $h = ['Accept: application/json'];
        foreach ($headers as $k => $v) {
            $h[] = "$k: $v";
        }
        if (is_array($body)) {
            $body = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $h[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $h,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new AdapterException("Could not reach $url: $error");
        }
        $decoded = json_decode((string) $raw, true);
        return [$status, $decoded ?? (string) $raw];
    }

    /** Short error text from a JSON error body, for logs and messages. */
    public static function errorText(mixed $body): string
    {
        if (is_array($body)) {
            return (string) ($body['error']['message'] ?? $body['message'] ?? $body['error_description'] ?? $body['error'] ?? json_encode($body));
        }
        return mb_substr((string) $body, 0, 200);
    }
}
