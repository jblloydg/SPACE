<?php

declare(strict_types=1);

/**
 * Settings and audit log.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\AuditLogController;
use App\Controllers\Api\V1\SettingsController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/settings', [SettingsController::class, 'index']);
    $r->put('/settings', [SettingsController::class, 'update']);
    $r->get('/audit-logs', [AuditLogController::class, 'index']);
};
