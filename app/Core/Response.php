<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Consistent JSON responses for the REST API (CLAUDE.md §20-A):
 *   success: {"ok": true,  "data": ..., "meta": {...}}
 *   error:   {"ok": false, "error": {"code": "CONFLICT", "message": "...", "fields": {...}}}
 *
 * "code" is a stable, machine-readable string the front end can switch on;
 * "fields" holds per-field validation messages ({"email": ["..."]}).
 */
final class Response
{
    /** HTTP status -> default error code. */
    private const CODES = [
        400 => 'BAD_REQUEST',
        401 => 'UNAUTHENTICATED',
        403 => 'FORBIDDEN',
        404 => 'NOT_FOUND',
        405 => 'METHOD_NOT_ALLOWED',
        409 => 'CONFLICT',
        422 => 'VALIDATION_FAILED',
        423 => 'LOCKED',
        429 => 'RATE_LIMITED',
        500 => 'SERVER_ERROR',
        503 => 'SERVICE_UNAVAILABLE',
    ];

    public static function json(mixed $data, int $status = 200, array $meta = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(
            ['ok' => true, 'data' => $data, 'meta' => (object) $meta],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    public static function created(mixed $data): void
    {
        self::json($data, 201);
    }

    public static function noContent(): void
    {
        http_response_code(204);
    }

    /**
     * @param array       $fields per-field messages, or debug details in local mode
     * @param string|null $code   overrides the default code for the status
     */
    public static function error(string $message, int $status, array $fields = [], ?string $code = null): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode([
            'ok'    => false,
            'error' => [
                'code'    => $code ?? self::codeFor($status),
                'message' => $message,
                'fields'  => (object) $fields,
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function codeFor(int $status): string
    {
        return self::CODES[$status] ?? ($status >= 500 ? 'SERVER_ERROR' : 'ERROR');
    }

    public static function redirect(string $to): void
    {
        // Only allow redirects inside this app (prevents open redirects).
        if (!str_starts_with($to, '/') || str_starts_with($to, '//')) {
            $to = '/';
        }
        header('Location: ' . View::url($to));
        http_response_code(302);
    }
}
