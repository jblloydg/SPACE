<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Services\SettingsService;

/**
 * Rate limiting (CLAUDE.md §12): at most N API calls per minute per caller
 * (setting api_rate_limit_per_minute, default 120). The caller is the API key,
 * else the logged-in user, else the IP address. Fixed one-minute windows are
 * counted in the rate_limits table. Over the limit -> 429 RATE_LIMITED.
 */
final class RateLimitMiddleware extends Middleware
{
    public function handle(Request $request): void
    {
        if ($request->isApi()) {
            $this->count($request);
        }
        $this->next->handle($request);
    }

    private function count(Request $request): void
    {
        $limit = SettingsService::int('api_rate_limit_per_minute', 120);
        $key = $request->header('X-API-Key');
        $bucket = $key !== null ? 'key:' . substr(hash('sha256', $key), 0, 16)
            : (Auth::id() !== null ? 'user:' . Auth::id() : 'ip:' . $request->ip());

        $db = Database::getInstance();
        $db->execute(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, NOW(), 1)
             ON DUPLICATE KEY UPDATE
                hits = IF(window_start < NOW() - INTERVAL 60 SECOND, 1, hits + 1),
                window_start = IF(window_start < NOW() - INTERVAL 60 SECOND, NOW(), window_start)',
            [$bucket]
        );
        $row = $db->fetch('SELECT hits, TIMESTAMPDIFF(SECOND, NOW(), window_start + INTERVAL 60 SECOND) AS reset_in FROM rate_limits WHERE bucket = ?', [$bucket]);
        header('X-RateLimit-Limit: ' . $limit);
        header('X-RateLimit-Remaining: ' . max(0, $limit - (int) $row['hits']));
        if ((int) $row['hits'] > $limit) {
            header('Retry-After: ' . max(1, (int) $row['reset_in']));
            throw new HttpException(429, 'Too many requests. Wait a minute and try again.', [], 'RATE_LIMITED');
        }
    }
}
