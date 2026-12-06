<?php

declare(strict_types=1);

/**
 * One-date class changes by the teacher: release, moved / online, overwrite a class.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\OverwriteController;
use App\Controllers\Api\V1\SlotController;
use App\Core\Router;

return static function (Router $r): void {
    $r->post('/meeting-slots/{id}/release', [SlotController::class, 'release']);
    $r->delete('/meeting-slots/{id}/release', [SlotController::class, 'unrelease']);
    $r->post('/meeting-slots/{id}/changes', [SlotController::class, 'change']);
    $r->post('/meeting-slots/{id}/overwrite', [OverwriteController::class, 'overwriteClass']);
    $r->get('/slot-changes', [SlotController::class, 'changes']);
    $r->delete('/slot-changes/{id}', [SlotController::class, 'undoChange']);
    $r->get('/slot-releases', [SlotController::class, 'releases']);
};
