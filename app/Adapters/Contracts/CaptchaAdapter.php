<?php

declare(strict_types=1);

namespace App\Adapters\Contracts;

/** Bot check on public forms. Real: Google reCAPTCHA v2. */
interface CaptchaAdapter
{
    /** Does the server check a token? */
    public function enabled(): bool;

    /** Key for the page widget; null = show no widget. */
    public function siteKey(): ?string;

    public function verify(?string $token, ?string $ip): bool;
}
