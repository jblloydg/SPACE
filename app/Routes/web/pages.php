<?php

declare(strict_types=1);

/**
 * Front-end pages (see PageController): the front end adds files under
 * app/Views/pages/<area>/ and they appear at /<area>/<page>. No route edits needed.
 */

use App\Controllers\Web\PageController;
use App\Core\Router;

return static function (Router $r): void {
    // Each area's dashboard: app/Views/pages/<area>/dashboard.php
    $r->get('/student', [PageController::class, 'dashboard'], ['auth' => true]);
    $r->get('/mayor', [PageController::class, 'dashboard'], ['auth' => true]);
    $r->get('/faculty', [PageController::class, 'dashboard'], ['auth' => true]);
    $r->get('/adviser', [PageController::class, 'dashboard'], ['auth' => true]);
    $r->get('/program-head', [PageController::class, 'dashboard'], ['auth' => true]);
    $r->get('/admin', [PageController::class, 'dashboard'], ['auth' => true]);
    // Any other page of an area: app/Views/pages/<area>/<page>.php ('app' = shared pages for every logged-in user)
    $r->get('/student/{page}', [PageController::class, 'show'], ['auth' => true]);
    $r->get('/mayor/{page}', [PageController::class, 'show'], ['auth' => true]);
    $r->get('/faculty/{page}', [PageController::class, 'show'], ['auth' => true]);
    $r->get('/adviser/{page}', [PageController::class, 'show'], ['auth' => true]);
    $r->get('/program-head/{page}', [PageController::class, 'show'], ['auth' => true]);
    $r->get('/admin/{page}', [PageController::class, 'show'], ['auth' => true]);
    $r->get('/app/{page}', [PageController::class, 'show'], ['auth' => true]);
};
