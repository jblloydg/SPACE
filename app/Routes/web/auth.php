<?php

declare(strict_types=1);

/**
 * Login, logout, Google callback and the dev-only login.
 * Web pages.
 */

use App\Controllers\Web\AuthController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/', [AuthController::class, 'loginPage']);
    $r->get('/login', [AuthController::class, 'loginPage']);
    $r->get('/auth/google', [AuthController::class, 'redirectToGoogle']);
    $r->get('/auth/google/callback', [AuthController::class, 'googleCallback']);
    $r->post('/logout', [AuthController::class, 'logout'], ['auth' => true]);

    // Dev-only login (CLAUDE.md §20-C): the route is NOT registered unless
    // APP_ENV=local and AUTH_DRIVER=dev; the controller also refuses non-local requests.
    if (AuthController::devLoginEnabled()) {
        $r->get('/dev/login', [AuthController::class, 'devLogin']);
    }
};
