<?php

declare(strict_types=1);

/**
 * API key management (admin). Paths are relative to /api/v1.
 */

use App\Controllers\Api\V1\ApiKeyController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/api-keys/scopes', [ApiKeyController::class, 'scopes']);
    $r->get('/api-keys', [ApiKeyController::class, 'index']);
    $r->post('/api-keys', [ApiKeyController::class, 'store']);
    $r->get('/api-keys/{id}', [ApiKeyController::class, 'show']);
    $r->post('/api-keys/{id}/revoke', [ApiKeyController::class, 'revoke']);
    $r->delete('/api-keys/{id}', [ApiKeyController::class, 'destroy']);
};
