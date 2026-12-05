<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Account QR (one per person, CLAUDE.md §4.11 — in v1.0.0 since Dec 5 2026).
 *
 * The QR holds "SPACE-QR:<random token>" — never the user id or student
 * number (§12). The token only works for attendance scanning; "reset" makes a
 * new one so a leaked screenshot stops working.
 *
 * Drawing the QR: chillerlan/php-qrcode (a PHP library, runs on our own
 * server; no third-party QR website ever sees the token). If the library is
 * not installed yet, the API returns the payload and the page can draw it with
 * a JavaScript QR library instead.
 * INTEGRATION: leader adds "chillerlan/php-qrcode" to composer.json (L-only file).
 */
final class QrService
{
    public const PREFIX = 'SPACE-QR:';

    /** The user's token, created on first use. */
    public static function tokenFor(int $userId): string
    {
        $db = Database::getInstance();
        $token = $db->fetchValue('SELECT qr_token FROM users WHERE id = ?', [$userId]);
        return $token ?: self::reset($userId);
    }

    /** New random token; the old QR stops working. */
    public static function reset(int $userId): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        Database::getInstance()->execute(
            'UPDATE users SET qr_token = ?, qr_token_rotated_at = NOW() WHERE id = ?',
            [$token, $userId]
        );
        AuditLogger::log(AuditLogger::QR_RESET, 'user', $userId);
        return $token;
    }

    /** {payload, svg|null, library} for GET /me/qr */
    public static function present(int $userId): array
    {
        $payload = self::PREFIX . self::tokenFor($userId);
        $svg = null;
        if (class_exists(\chillerlan\QRCode\QRCode::class)) {
            $svg = (new \chillerlan\QRCode\QRCode())->render($payload); // data:image/svg+xml;base64,…
        }
        return [
            'payload' => $payload,
            'svg'     => $svg,
            'library' => $svg === null ? 'not installed: draw the payload in the browser' : 'chillerlan/php-qrcode',
            'note'    => 'Show this to your teacher (or class mayor) to be marked present. Reset it if someone copied it.',
        ];
    }
}
