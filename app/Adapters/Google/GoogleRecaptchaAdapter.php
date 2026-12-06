<?php

declare(strict_types=1);

namespace App\Adapters\Google;

use App\Adapters\Contracts\CaptchaAdapter;
use App\Adapters\Http;
use App\Core\Env;
use Throwable;

/** Google reCAPTCHA v2 checkbox: the page shows the widget with the site key, the server verifies the token. */
final class GoogleRecaptchaAdapter implements CaptchaAdapter
{
    public function enabled(): bool
    {
        return (string) Env::get('RECAPTCHA_SITE_KEY', '') !== '' && (string) Env::get('RECAPTCHA_SECRET_KEY', '') !== '';
    }

    public function siteKey(): ?string
    {
        return Env::get('RECAPTCHA_SITE_KEY') ?: null;
    }

    public function verify(?string $token, ?string $ip): bool
    {
        if (!$this->enabled() || $token === null || $token === '') {
            return false;
        }
        try {
            [$status, $body] = Http::request('POST', (string) Env::get('RECAPTCHA_VERIFY_URL', 'https://www.google.com/recaptcha/api/siteverify'),
                ['Content-Type' => 'application/x-www-form-urlencoded'],
                http_build_query(['secret' => Env::get('RECAPTCHA_SECRET_KEY'), 'response' => $token, 'remoteip' => $ip]));
        } catch (Throwable) {
            return false; // cannot check -> treat as not passed
        }
        return $status === 200 && is_array($body) && ($body['success'] ?? false) === true;
    }
}
