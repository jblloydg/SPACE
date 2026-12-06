<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Services\HousekeepingService;
use Throwable;

/**
 * Runs the once-a-minute clean-up (HousekeepingService) before the request.
 * A failure here never blocks the request itself; it is only logged.
 */
final class HousekeepingMiddleware extends Middleware
{
    public function handle(Request $request): void
    {
        if ($request->isApi()) {
            try {
                HousekeepingService::run();
            } catch (Throwable $e) {
                error_log('Housekeeping failed: ' . $e->getMessage());
            }
        }
        $this->next->handle($request);
    }
}
