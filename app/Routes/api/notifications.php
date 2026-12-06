<?php

declare(strict_types=1);

/**
 * In-app notifications (bell).
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\NotificationController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/notifications', [NotificationController::class, 'index']);
    $r->post('/notifications/read-all', [NotificationController::class, 'readAll']);
    $r->post('/notifications/{id}/read', [NotificationController::class, 'read']);
    $r->delete('/notifications/{id}', [NotificationController::class, 'destroy']);
};
