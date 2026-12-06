<?php

declare(strict_types=1);

namespace App\Adapters\Fake;

use App\Adapters\Contracts\CaptchaAdapter;
use App\Adapters\FakeLog;

/**
 * The check runs offline but accepts everything except the token "fail" (so the
 * refusal path can be tested). No site key, so no widget is shown on the page.
 */
final class FakeCaptchaAdapter implements CaptchaAdapter
{
    public function enabled(): bool
    {
        return true; // the check runs; siteKey() is null, so pages show no widget
    }

    public function siteKey(): ?string
    {
        return null;
    }

    public function verify(?string $token, ?string $ip): bool
    {
        $ok = $token !== 'fail';
        FakeLog::write('recaptcha', ($ok ? 'PASS' : 'FAIL') . " from $ip");
        return $ok;
    }
}
