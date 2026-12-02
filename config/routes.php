<?php

declare(strict_types=1);

/**
 * All URLs of the application.
 * Web pages first, then the REST API under /api/v1 (all require login;
 * every POST/PUT/PATCH/DELETE requires the CSRF token — header X-CSRF-Token).
 */

use App\Controllers\Api\V1\AttendanceRecordController;
use App\Controllers\Api\V1\AttendanceSessionController;
use App\Controllers\Api\V1\AuditLogController;
use App\Controllers\Api\V1\EnrollmentController;
use App\Controllers\Api\V1\JoinRequestController;
use App\Controllers\Api\V1\MeController;
use App\Controllers\Api\V1\MeetingSlotController;
use App\Controllers\Api\V1\OfferingController;
use App\Controllers\Api\V1\PreElectiveController;
use App\Controllers\Api\V1\SectionController;
use App\Controllers\Api\V1\SettingsController;
use App\Controllers\Api\V1\StudentScheduleController;
use App\Controllers\Api\V1\SubjectController;
use App\Controllers\Api\V1\TermController;
use App\Controllers\Api\V1\UserController;
use App\Controllers\Web\AuthController;
use App\Controllers\Web\DemoController;
use App\Controllers\Web\ProfileController;
use App\Core\Router;

return static function (Router $r): void {
    // ---------------- Web pages ----------------
    $r->get('/', [AuthController::class, 'loginPage']);
    $r->get('/login', [AuthController::class, 'loginPage']);
    $r->get('/auth/google', [AuthController::class, 'redirectToGoogle']);
    $r->get('/auth/google/callback', [AuthController::class, 'googleCallback']);
    $r->get('/dev/login', [AuthController::class, 'devLogin']);   // 404 unless APP_ENV=local + DEV_LOGIN=true
    $r->post('/logout', [AuthController::class, 'logout'], ['auth' => true]);

    $r->get('/profile', [ProfileController::class, 'show'], ['auth' => true]);
    $r->post('/profile/step1', [ProfileController::class, 'saveStep1'], ['auth' => true]);
    $r->post('/profile', [ProfileController::class, 'save'], ['auth' => true]);

    $r->get('/demo/state', [DemoController::class, 'state'], ['auth' => true]);
    $r->post('/demo/preferences', [DemoController::class, 'savePreferences'], ['auth' => true]);
    $r->post('/demo/active-role', [DemoController::class, 'switchRole'], ['auth' => true]);

    // ---------------- REST API v1 ----------------
    $r->group('/api/v1', ['auth' => true], static function (Router $r): void {
        // Current user, profile, role switch, cookie preferences
        $r->get('/me', [MeController::class, 'show']);
        $r->put('/me/profile', [MeController::class, 'updateProfile']);
        $r->post('/me/active-role', [MeController::class, 'switchRole']);
        $r->get('/me/preferences', [MeController::class, 'getPreferences']);
        $r->put('/me/preferences', [MeController::class, 'setPreferences']);
        $r->post('/me/recent-rooms', [MeController::class, 'pushRecentRoom']);
        $r->get('/me/schedule', [StudentScheduleController::class, 'mine']);

        // Academic structure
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

        // Joining and class lists
        $r->resource('/join-requests', JoinRequestController::class);
        $r->post('/join-requests/{id}/confirm', [JoinRequestController::class, 'confirm']);
        $r->post('/join-requests/{id}/reject', [JoinRequestController::class, 'reject']);
        $r->resource('/enrollments', EnrollmentController::class);

        // Users
        $r->resource('/users', UserController::class);
        $r->put('/users/{id}/roles', [UserController::class, 'updateRoles']);

        // Attendance
        $r->resource('/attendance-sessions', AttendanceSessionController::class);
        $r->post('/attendance-sessions/{id}/records', [AttendanceSessionController::class, 'mark']);
        $r->resource('/attendance-records', AttendanceRecordController::class);

        // Schedules
        $r->get('/students/{id}/schedule', [StudentScheduleController::class, 'show']);

        // Admin
        $r->get('/settings', [SettingsController::class, 'index']);
        $r->put('/settings', [SettingsController::class, 'update']);
        $r->get('/audit-logs', [AuditLogController::class, 'index']);
    });
};
