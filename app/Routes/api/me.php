<?php

declare(strict_types=1);

/**
 * Current user, profile, role switch, cookie preferences.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\MeController;
use App\Controllers\Api\V1\StudentScheduleController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/me', [MeController::class, 'show']);
    $r->put('/me/profile', [MeController::class, 'updateProfile']);
    $r->post('/me/active-role', [MeController::class, 'switchRole']);
    $r->get('/me/preferences', [MeController::class, 'getPreferences']);
    $r->put('/me/preferences', [MeController::class, 'setPreferences']);
    $r->post('/me/recent-rooms', [MeController::class, 'pushRecentRoom']);
    $r->get('/me/schedule', [StudentScheduleController::class, 'mine']);
    $r->get('/me/qr', [MeController::class, 'qr']);
    $r->post('/me/qr/reset', [MeController::class, 'resetQr']);
};
