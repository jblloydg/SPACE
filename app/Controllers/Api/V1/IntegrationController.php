<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Services\IntegrationService;

/**
 * Outside services, for the Admin (settings.manage):
 *   GET  /integrations                 drivers (fake/real), calendar sync health, recent failures
 *   POST /integrations/test-email      {"to"?}  send a test email now (checks the Brevo key + verified sender)
 *   POST /integrations/calendar-sync   {"full"?: true}  run the shared-calendar sync now (it also runs once a
 *                                      minute); full = send every event again (after events were deleted in Google)
 */
final class IntegrationController extends Controller
{
    public function index(): void
    {
        $this->authorize('settings.manage');
        $this->json(IntegrationService::status());
    }

    public function testEmail(): void
    {
        $admin = $this->authorize('settings.manage');
        $data = $this->validate(['to' => 'nullable|email'], false);
        $this->json(IntegrationService::testEmail($admin, $data['to'] ?? null));
    }

    public function calendarSync(): void
    {
        $this->authorize('settings.manage');
        $data = $this->validate(['full' => 'nullable|bool'], false);
        $this->json(IntegrationService::syncCalendar((bool) ($data['full'] ?? false)));
    }
}
