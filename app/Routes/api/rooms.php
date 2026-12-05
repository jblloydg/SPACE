<?php

declare(strict_types=1);

/**
 * Rooms: admin CRUD (delete = hide), photos, Vacant Room Finder, room schedule.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\RoomController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/rooms/vacant', [RoomController::class, 'vacant']);
    $r->resource('/rooms', RoomController::class);
    $r->get('/rooms/{id}/schedule', [RoomController::class, 'schedule']);
    $r->post('/rooms/{id}/photos', [RoomController::class, 'addPhoto']);
    $r->delete('/rooms/{id}/photos/{photoId}', [RoomController::class, 'deletePhoto']);
};
