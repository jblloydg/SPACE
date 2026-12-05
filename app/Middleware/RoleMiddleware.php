<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;

/**
 * Role / permission check before the controller runs.
 *  - Route option permission => 'rooms.manage': the user's roles must allow it.
 *    (Controllers still check "for this specific record", e.g. own class.)
 *  - API keys: the key's scopes must cover the module, e.g. "rooms:read",
 *    "reservations:write" (write includes read), "rooms:*" or "*".
 */
final class RoleMiddleware extends Middleware
{
    public function handle(Request $request): void
    {
        if (!empty($this->options['permission'])) {
            Auth::authorize($this->options['permission']);
        }
        $key = Auth::apiKey();
        if ($key !== null) {
            $module = explode('/', trim(substr($request->path(), strlen('/api/v1')), '/'))[0] ?: 'me';
            $need = $request->method() === 'GET' ? 'read' : 'write';
            $scopes = $key['scopes'];
            $ok = in_array('*', $scopes, true) || in_array("$module:*", $scopes, true)
                || in_array("$module:$need", $scopes, true) || ($need === 'read' && in_array("$module:write", $scopes, true));
            if (!$ok) {
                throw new HttpException(403, "This API key has no \"$module:$need\" scope.", [], 'SCOPE_MISSING');
            }
        }
        $this->next->handle($request);
    }
}
