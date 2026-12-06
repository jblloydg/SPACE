<?php

declare(strict_types=1);

namespace App\Adapters\Brevo;

use App\Adapters\AdapterException;
use App\Adapters\Contracts\MailAdapter;
use App\Adapters\Http;
use App\Core\Env;

/**
 * Brevo transactional email (POST /v3/smtp/email). Needs BREVO_API_KEY and a
 * VERIFIED sender address in MAIL_FROM_ADDRESS (CLAUDE.md §8: verify it early).
 */
final class BrevoMailAdapter implements MailAdapter
{
    public function send(string $toEmail, string $toName, string $subject, string $text, ?string $html = null): void
    {
        $key = (string) Env::get('BREVO_API_KEY', '');
        $from = (string) Env::get('MAIL_FROM_ADDRESS', '');
        if ($key === '' || $from === '') {
            throw new AdapterException('Brevo is not configured (BREVO_API_KEY, MAIL_FROM_ADDRESS).');
        }
        [$status, $body] = Http::request('POST', rtrim((string) Env::get('BREVO_API_BASE', 'https://api.brevo.com/v3'), '/') . '/smtp/email',
            ['api-key' => $key],
            [
                'sender'      => ['email' => $from, 'name' => (string) Env::get('MAIL_FROM_NAME', 'SPACE')],
                'to'          => [['email' => $toEmail, 'name' => $toName !== '' ? $toName : $toEmail]],
                'subject'     => $subject,
                'textContent' => $text,
                'htmlContent' => $html ?? '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</p>',
            ]
        );
        if ($status < 200 || $status >= 300) {
            throw new AdapterException("Brevo refused the email ($status): " . Http::errorText($body));
        }
    }
}
