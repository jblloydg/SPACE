<?php

declare(strict_types=1);

/**
 * First-login profile form (2 steps; step 1 is kept in the session).
 * Web pages.
 */

use App\Controllers\Web\ProfileController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/profile', [ProfileController::class, 'show'], ['auth' => true]);
    $r->post('/profile/step1', [ProfileController::class, 'saveStep1'], ['auth' => true]);
    $r->post('/profile', [ProfileController::class, 'save'], ['auth' => true]);
};
