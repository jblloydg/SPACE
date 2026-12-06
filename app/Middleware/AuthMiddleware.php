<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/** Route option auth=true: must be logged in (session or API key). API -> 401, pages -> /login. */
final class AuthMiddleware extends Middleware
{
    public function handle(Request $request): void
    {
        if (($this->options['auth'] ?? false) && Auth::user() === null) {
            if ($request->isApi()) {
                throw new HttpException(401, 'Please log in first.', [], 'UNAUTHENTICATED');
            }
            Session::flash('info', 'Please log in first.');
            Response::redirect('/login');
            return;
        }
        $this->next->handle($request);
    }
}
