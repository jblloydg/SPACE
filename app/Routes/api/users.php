<?php

declare(strict_types=1);

/**
 * Users and role assignment.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\UserController;
use App\Core\Router;

return static function (Router $r): void {
    $r->resource('/users', UserController::class);
    $r->put('/users/{id}/roles', [UserController::class, 'updateRoles']);
};
