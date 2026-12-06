<?php

declare(strict_types=1);

namespace App\Services;

use App\Patterns\Observer\EventBus;

/**
 * Tell someone something. Publishes a "notification" event (OBSERVER pattern):
 *   - InAppNotificationObserver writes the bell row (`notifications`),
 *   - EmailNotificationObserver emails it after the change is saved (Brevo, or
 *     storage/logs/mail.log with MAIL_DRIVER=fake; admin setting email_notifications).
 */
final class NotificationService
{
    public static function notify(?int $userId, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        if ($userId === null) {
            return;
        }
        EventBus::publish('notification', ['user_id' => $userId, 'type' => $type, 'title' => $title, 'body' => $body, 'link' => $link]);
    }

    /** Same message to many people (duplicates removed). */
    public static function notifyMany(array $userIds, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        foreach (array_unique(array_filter(array_map('intval', $userIds))) as $id) {
            self::notify($id, $type, $title, $body, $link);
        }
    }
}
