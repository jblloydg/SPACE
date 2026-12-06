<?php

declare(strict_types=1);

/**
 * /demo/state: shows session and cookie contents for the defense (CLAUDE.md §11).
 * Web pages.
 */

use App\Controllers\Web\DemoController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/demo/state', [DemoController::class, 'state'], ['auth' => true]);
    $r->post('/demo/preferences', [DemoController::class, 'savePreferences'], ['auth' => true]);
    $r->post('/demo/active-role', [DemoController::class, 'switchRole'], ['auth' => true]);
};
