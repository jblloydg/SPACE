<?php

declare(strict_types=1);

/**
 * Outside services (leader's adapters): integrations status, imports from
 * Google Sheets / CSV, report exports. Paths are relative to /api/v1.
 * (GET /api/v1/config is public and registered in config/routes.php.)
 */

use App\Controllers\Api\V1\ExportController;
use App\Controllers\Api\V1\ImportController;
use App\Controllers\Api\V1\IntegrationController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/integrations', [IntegrationController::class, 'index']);
    $r->post('/integrations/test-email', [IntegrationController::class, 'testEmail']);
    $r->post('/integrations/calendar-sync', [IntegrationController::class, 'calendarSync']);
    $r->post('/imports/{type}', [ImportController::class, 'store']);
    $r->get('/exports/{report}', [ExportController::class, 'show']);
    $r->post('/exports/{report}', [ExportController::class, 'store']);
};
