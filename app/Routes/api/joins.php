<?php

declare(strict_types=1);

/**
 * Join requests and class lists (enrollments).
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\EnrollmentController;
use App\Controllers\Api\V1\JoinRequestController;
use App\Core\Router;

return static function (Router $r): void {
    $r->resource('/join-requests', JoinRequestController::class);
    $r->post('/join-requests/{id}/confirm', [JoinRequestController::class, 'confirm']);
    $r->post('/join-requests/{id}/reject', [JoinRequestController::class, 'reject']);
    $r->resource('/enrollments', EnrollmentController::class);
};
