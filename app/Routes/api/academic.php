<?php

declare(strict_types=1);

/**
 * Terms, pre-electives, sections, subjects, offerings (claims), meeting slots.
 * Paths are relative to /api/v1 (login required; CSRF or API key on writes).
 */

use App\Controllers\Api\V1\MeetingSlotController;
use App\Controllers\Api\V1\OfferingController;
use App\Controllers\Api\V1\PreElectiveController;
use App\Controllers\Api\V1\SectionController;
use App\Controllers\Api\V1\SubjectController;
use App\Controllers\Api\V1\TermController;
use App\Core\Router;

return static function (Router $r): void {
    $r->resource('/terms', TermController::class);
    $r->post('/terms/{id}/activate', [TermController::class, 'activate']);
    $r->resource('/pre-electives', PreElectiveController::class);
    $r->get('/sections/preview-code', [SectionController::class, 'previewCode']);
    $r->resource('/sections', SectionController::class);
    $r->resource('/subjects', SubjectController::class);
    $r->resource('/offerings', OfferingController::class);
    $r->post('/offerings/{id}/claim', [OfferingController::class, 'claim']);
    $r->post('/offerings/{id}/unclaim', [OfferingController::class, 'unclaim']);
    $r->post('/offerings/{id}/reassign', [OfferingController::class, 'reassign']);
    $r->resource('/meeting-slots', MeetingSlotController::class);
};
