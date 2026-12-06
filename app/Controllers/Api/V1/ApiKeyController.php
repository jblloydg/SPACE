<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Services\ApiKeyService;

/**
 * /api/v1/api-keys — admin only (CLAUDE.md §3).
 *   GET    /api-keys            list (never shows the key or its hash)
 *   GET    /api-keys/scopes     the modules a scope can name
 *   POST   /api-keys            {"name","user_id"?,"scopes":["rooms:read","reservations:write"],"expires_at"?}
 *                               -> the full key, shown ONCE
 *   GET    /api-keys/{id}
 *   POST   /api-keys/{id}/revoke
 *   DELETE /api-keys/{id}       = revoke (kept for the audit trail)
 * Use a key: header "X-API-Key: space_…" on any /api/v1 call (no login, no CSRF).
 */
final class ApiKeyController extends Controller
{
    public function index(): void
    {
        $this->authorize('api_keys.manage');
        $this->json(ApiKeyService::list());
    }

    public function scopes(): void
    {
        $this->authorize('api_keys.manage');
        $this->json(['modules' => ApiKeyService::MODULES, 'levels' => ['read', 'write', '*'], 'examples' => ['rooms:read', 'reservations:write', 'reports:*', '*']]);
    }

    public function show(string $id): void
    {
        $this->authorize('api_keys.manage');
        $this->json(ApiKeyService::find((int) $id));
    }

    public function store(): void
    {
        $admin = $this->authorize('api_keys.manage');
        $data = $this->validate([
            'name'       => 'required|string|max:100',
            'user_id'    => 'nullable|int|exists:users,id',
            'scopes'     => 'nullable|array',
            'expires_at' => 'nullable|date',
        ]);
        $this->created(ApiKeyService::create($admin, $data));
    }

    public function revoke(string $id): void
    {
        $this->authorize('api_keys.manage');
        $this->json(ApiKeyService::revoke((int) $id));
    }

    public function destroy(string $id): void
    {
        $this->revoke($id);
    }
}
