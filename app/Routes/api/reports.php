<?php

declare(strict_types=1);

/**
 * Dashboards and reports (Program Head + admin; teachers: own load).
 * Paths are relative to /api/v1.
 */

use App\Controllers\Api\V1\ReportController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/reports/summary', [ReportController::class, 'summary']);
    $r->get('/reports/daily', [ReportController::class, 'daily']);
    $r->get('/reports/faculty-activity', [ReportController::class, 'facultyActivity']);
    $r->get('/reports/teaching-load', [ReportController::class, 'teachingLoad']);
    $r->get('/reports/room-usage', [ReportController::class, 'roomUsage']);
    $r->get('/faculty/{id}/load', [ReportController::class, 'facultyLoad']);
};
