<?php

declare(strict_types=1);

/**
 * Student schedules (My Schedule).
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\StudentScheduleController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/students/{id}/schedule', [StudentScheduleController::class, 'show']);
};
