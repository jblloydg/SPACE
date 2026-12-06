<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * What LoginService needs from ANY login provider (Adapter pattern target).
 * GoogleAuthAdapter adapts Google's OAuth API to this small interface, so
 * LoginService never deals with Google-specific URLs or JSON.
 *
 * If the team already has its own GoogleAuthAdapter, make it implement this
 * interface (two methods) and nothing else needs to change.
 */
interface IdentityProviderAdapter
{
    /** URL to send the browser to. $state is our anti-CSRF value for the OAuth round-trip. */
    public function getAuthorizationUrl(string $state): string;

    /**
     * Exchanges the ?code= from the callback for the user's verified identity.
     *
     * @return array{sub: string, email: string, email_verified: bool, hd: ?string,
     *               given_name: ?string, family_name: ?string, picture: ?string}
     */
    public function fetchIdentity(string $code): array;
}
