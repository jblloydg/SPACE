<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * In-app notifications (the bell). One row per person in `notifications`.
 *
 * INTEGRATION: the leader's Observer wiring (CLAUDE.md §9) should also send the
 * same event by email (Brevo MailAdapter) and update the shared Calendar. Until
 * then this service writes the in-app row only, which works fully offline.
 */
final class NotificationService
{
    public static function notify(?int $userId, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        if ($userId === null) {
            return;
        }
        Database::getInstance()->insert(
            'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)',
            [$userId, $type, mb_substr($title, 0, 150), $body === null ? null : mb_substr($body, 0, 500), $link]
        );
        // INTEGRATION: Observer -> MailAdapter (Brevo) for the same event.
    }

    /** Same message to many people (duplicates removed). */
    public static function notifyMany(array $userIds, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        foreach (array_unique(array_filter(array_map('intval', $userIds))) as $id) {
            self::notify($id, $type, $title, $body, $link);
        }
    }
}
