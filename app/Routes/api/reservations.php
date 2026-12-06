<?php

declare(strict_types=1);

/**
 * Reservations, queue, overwrites and slot locks (CLAUDE.md §4.6–§4.10).
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\OverwriteController;
use App\Controllers\Api\V1\QueueController;
use App\Controllers\Api\V1\ReservationController;
use App\Controllers\Api\V1\SlotLockController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/reservations/types', [ReservationController::class, 'types']);
    $r->post('/reservations/check', [ReservationController::class, 'check']);
    $r->resource('/reservations', ReservationController::class);
    $r->post('/reservations/{id}/approve', [ReservationController::class, 'approve']);
    $r->post('/reservations/{id}/reject', [ReservationController::class, 'reject']);
    $r->post('/reservations/{id}/cancel', [ReservationController::class, 'cancel']);
    $r->post('/reservations/{id}/queue', [ReservationController::class, 'queue']);
    $r->post('/reservations/{id}/overwrite', [ReservationController::class, 'overwrite']);

    $r->get('/queue', [QueueController::class, 'index']);
    $r->post('/queue', [QueueController::class, 'store']);
    $r->get('/queue/{id}', [QueueController::class, 'show']);
    $r->delete('/queue/{id}', [QueueController::class, 'destroy']);

    $r->get('/overwrites', [OverwriteController::class, 'index']);
    $r->get('/overwrites/{id}', [OverwriteController::class, 'show']);
    $r->post('/overwrites/{id}/undo', [OverwriteController::class, 'undo']);

    $r->get('/slot-locks/status', [SlotLockController::class, 'status']);
    $r->post('/slot-locks', [SlotLockController::class, 'take']);
    $r->delete('/slot-locks', [SlotLockController::class, 'release']);
};
