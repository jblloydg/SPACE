<?php

declare(strict_types=1);

namespace App\Patterns\Observer\Observers;

use App\Adapters\Adapters;
use App\Core\Database;
use App\Core\Env;
use App\Patterns\Observer\BestEffort;
use App\Patterns\Observer\EventBus;
use App\Patterns\Observer\Observer;
use App\Services\SettingsService;
use Throwable;

/**
 * Sends the same notification by email (Brevo, or storage/logs/mail.log with the
 * fake driver) — after the change is saved. Admin switch: setting
 * email_notifications (on by default).
 */
final class EmailNotificationObserver implements Observer, BestEffort
{
    public function update(string $event, array $data): void
    {
        if (SettingsService::get('email_notifications', '1') === '0') {
            return;
        }
        $db = Database::getInstance();
        $user = $db->fetch("SELECT email, first_name, last_name FROM users WHERE id = ? AND status = 'ACTIVE'", [$data['user_id']]);
        if ($user === null || empty($user['email'])) {
            return;
        }
        $db->afterCommit(function () use ($user, $data): void {
            $link = $data['link'] ? rtrim((string) Env::get('APP_URL', ''), '/') . $data['link'] : null;
            $text = trim(($data['body'] ?? '') . ($link ? "\n\nOpen SPACE: $link" : '') . "\n\n— SPACE, IT Program");
            try {
                Adapters::mail()->send($user['email'], trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')), 'SPACE: ' . $data['title'], $text);
            } catch (Throwable $e) {
                EventBus::logFailure($this, 'notification', $e);
            }
        });
    }
}
