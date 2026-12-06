<?php

declare(strict_types=1);

namespace App\Adapters\Contracts;

/** Sends one transactional email. Real: Brevo. Fake: storage/logs/mail.log. */
interface MailAdapter
{
    /** @throws \App\Adapters\AdapterException */
    public function send(string $toEmail, string $toName, string $subject, string $text, ?string $html = null): void;
}
