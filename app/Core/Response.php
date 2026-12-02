<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Consistent JSON responses for the REST API:
 *   success: {"data": ..., "meta": {...}}
 *   error:   {"error": {"message": "...", "details": {...}}}
 */
final class Response
{
    public static function json(mixed $data, int $status = 200, array $meta = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        $payload = ['data' => $data];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function created(mixed $data): void
    {
        self::json($data, 201);
    }

    public static function noContent(): void
    {
        http_response_code(204);
    }

    public static function error(string $message, int $status, array $details = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        $error = ['message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        echo json_encode(['error' => $error], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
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
