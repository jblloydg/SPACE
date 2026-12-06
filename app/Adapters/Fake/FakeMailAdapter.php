<?php

declare(strict_types=1);

namespace App\Adapters\Fake;

use App\Adapters\Contracts\MailAdapter;
use App\Adapters\FakeLog;

/** Writes the email to storage/logs/mail.log instead of sending it. */
final class FakeMailAdapter implements MailAdapter
{
    public function send(string $toEmail, string $toName, string $subject, string $text, ?string $html = null): void
    {
        FakeLog::write('mail', "TO <$toEmail> \"$toName\" | $subject | " . str_replace("\n", ' / ', mb_substr($text, 0, 300)));
    }
}
