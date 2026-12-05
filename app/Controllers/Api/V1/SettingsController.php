<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\ValidationException;
use App\Services\SettingsService;

/** /api/v1/settings — admin-configurable values (e.g. Student ID format). */
final class SettingsController extends Controller
{
    public function index(): void
    {
        $this->user();
        $this->json(SettingsService::all());
    }

    /** PUT {"student_id_pattern":"^[0-9]{4}-[0-9]{5}$","student_id_example":"2026-00001"} */
    public function update(): void
    {
        $admin = $this->authorize('settings.manage');
        $input = $this->request->all();
        unset($input['_csrf'], $input['_method']);
        if ($input === []) {
            throw new ValidationException(['settings' => ['Nothing to update.']]);
        }
        // The approval switch is changed only by a signed-in admin account, never through an API key.
        if (array_key_exists('booking_approval_required', $input) && \App\Core\Auth::apiKey() !== null) {
            throw new \App\Core\HttpException(403, 'Only an admin account (signed in) can turn booking approval on or off, not an API key.', [], 'ADMIN_ACCOUNT_ONLY');
        }
        foreach ($input as $key => $value) {
            SettingsService::set((string) $key, trim((string) $value), $admin->id);
        }
        $this->json(SettingsService::all());
    }
}
