<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;

/**
 * CSRF token on every POST/PUT/PATCH/DELETE made with the login cookie
 * (CLAUDE.md §12). Requests authenticated with an API key carry no cookie, so a
 * malicious site cannot forge them — they skip this check.
 * Route option csrf=false turns it off for a route.
 */
final class CsrfMiddleware extends Middleware
{
    public function handle(Request $request): void
    {
        $unsafe = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        if ($unsafe && ($this->options['csrf'] ?? true) && Auth::apiKey() === null) {
            Csrf::verify($request);
        }
        $this->next->handle($request);
    }
}
