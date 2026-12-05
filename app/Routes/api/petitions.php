<?php

declare(strict_types=1);

/**
 * Petitions, announcements and the approvals inbox. Paths are relative to /api/v1.
 */

use App\Controllers\Api\V1\AnnouncementController;
use App\Controllers\Api\V1\ApprovalController;
use App\Controllers\Api\V1\PetitionController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/petitions/demand', [PetitionController::class, 'demandBySubject']);
    $r->get('/petitions', [PetitionController::class, 'index']);
    $r->post('/petitions', [PetitionController::class, 'store']);
    $r->get('/petitions/{id}', [PetitionController::class, 'show']);
    $r->get('/petitions/{id}/demand', [PetitionController::class, 'demand']);
    $r->post('/petitions/{id}/sign', [PetitionController::class, 'sign']);
    $r->delete('/petitions/{id}/sign', [PetitionController::class, 'unsign']);
    $r->post('/petitions/{id}/open', [PetitionController::class, 'open']);
    $r->post('/petitions/{id}/claim', [PetitionController::class, 'claim']);
    $r->post('/petitions/{id}/confirm-claim', [PetitionController::class, 'confirmClaim']);
    $r->post('/petitions/{id}/schedule', [PetitionController::class, 'schedule']);
    $r->post('/petitions/{id}/close', [PetitionController::class, 'close']);
    $r->post('/petitions/{id}/cancel', [PetitionController::class, 'cancel']);

    $r->resource('/announcements', AnnouncementController::class);
    $r->get('/approvals', [ApprovalController::class, 'index']);
};
