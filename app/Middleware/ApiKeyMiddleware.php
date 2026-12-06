<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Services\ApiKeyService;

/**
 * API-key authentication for the REST API (final requirement #3, CLAUDE.md §12).
 * Programs (Postman, other systems) send "X-API-Key: space_…". The key is
 * hashed and looked up; it must not be revoked or expired. The request then
 * acts as the key's user, limited further by the key's scopes (RoleMiddleware).
 * People using the website keep using their Google login session instead.
 */
final class ApiKeyMiddleware extends Middleware
{
    public function handle(Request $request): void
    {
        $key = $request->header('X-API-Key');
        if ($key !== null && $request->isApi()) {
            [$row, $user] = ApiKeyService::authenticate($key)
                ?? throw new HttpException(401, 'Invalid, revoked or expired API key.', [], 'INVALID_API_KEY');
            Auth::actAs($user, $row);
        }
        $this->next->handle($request);
    }
}
