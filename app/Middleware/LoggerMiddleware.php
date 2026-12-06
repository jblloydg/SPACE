<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use Throwable;

/**
 * Logs every API call (method, path, status, time taken, who) to
 * storage/logs/api.log — handy for the bug hunt and performance tests.
 * Wraps everything, so it also logs requests that were refused.
 */
final class LoggerMiddleware extends Middleware
{
    public function handle(Request $request): void
    {
        $started = microtime(true);
        $status = null;
        try {
            $this->next->handle($request);
        } catch (HttpException $e) {
            $status = $e->status();   // refused: the front controller sends this status after us
            throw $e;
        } catch (Throwable $e) {
            $status = 500;
            throw $e;
        } finally {
            if ($request->isApi()) {
                $this->write($request, $started, $status ?? (http_response_code() ?: 200));
            }
        }
    }

    private function write(Request $request, float $started, int $status): void
    {
        $dir = __DIR__ . '/../../storage/logs';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $who = Auth::apiKey() !== null ? 'key:' . Auth::apiKey()['id'] : (Auth::id() !== null ? 'user:' . Auth::id() : 'guest');
        $line = sprintf(
            "%s %s %s %d %dms %s %s \"%s\"\n",
            date('Y-m-d H:i:s'), $request->method(), $request->path(), $status,
            (int) round((microtime(true) - $started) * 1000), $who, $request->ip(),
            str_replace('"', "'", mb_substr($request->userAgent(), 0, 120))
        );
        @file_put_contents("$dir/api.log", $line, FILE_APPEND | LOCK_EX);
    }
}
