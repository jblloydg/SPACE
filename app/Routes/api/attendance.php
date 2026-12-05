<?php

declare(strict_types=1);

/**
 * Attendance sessions and records: manual roll call, room used, QR scanning.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\AttendanceRecordController;
use App\Controllers\Api\V1\AttendanceSessionController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/attendance-sessions/room-suggestion', [AttendanceSessionController::class, 'roomSuggestion']);
    $r->get('/attendance-sessions/qr-open', [AttendanceSessionController::class, 'qrOpen']);
    $r->resource('/attendance-sessions', AttendanceSessionController::class);
    $r->put('/attendance-sessions/{id}/qr-mode', [AttendanceSessionController::class, 'qrMode']);
    $r->post('/attendance-sessions/{id}/scan', [AttendanceSessionController::class, 'scan']);
    $r->post('/attendance-sessions/{id}/records', [AttendanceSessionController::class, 'mark']);
    $r->resource('/attendance-records', AttendanceRecordController::class);
};
