<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Services\IntegrationService;

/**
 * GET /api/v1/config — PUBLIC (no login): what the pages need before sign-in:
 * app name, school email domain, sign-in mode (google|dev), reCAPTCHA site key,
 * the 15-minute time grid, time zone. Never secrets.
 */
final class ConfigController extends Controller
{
    public function show(): void
    {
        $this->json(IntegrationService::publicConfig());
    }
}
