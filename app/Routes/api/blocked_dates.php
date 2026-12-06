<?php

declare(strict_types=1);

/**
 * Holidays, admin blocks and class suspensions.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\BlockedDateController;
use App\Core\Router;

return static function (Router $r): void {
    $r->post('/blocked-dates/sync', [BlockedDateController::class, 'sync']); // copy public holidays (Nager.Date)
    $r->resource('/blocked-dates', BlockedDateController::class);
};
