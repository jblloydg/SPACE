<?php

declare(strict_types=1);

/**
 * Student schedules (My Schedule) and teacher timetables.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\FacultyScheduleController;
use App\Controllers\Api\V1\StudentScheduleController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/students/{id}/schedule', [StudentScheduleController::class, 'show']);
    $r->get('/faculty/{id}/schedule', [FacultyScheduleController::class, 'show']);
    $r->get('/me/timetable', [FacultyScheduleController::class, 'mine']);
};
