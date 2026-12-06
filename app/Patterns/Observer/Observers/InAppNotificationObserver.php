<?php

declare(strict_types=1);

namespace App\Patterns\Observer\Observers;

use App\Core\Database;
use App\Patterns\Observer\Observer;

/** The bell: one `notifications` row per person. Works fully offline. */
final class InAppNotificationObserver implements Observer
{
    public function update(string $event, array $data): void
    {
        Database::getInstance()->insert(
            'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)',
            [$data['user_id'], $data['type'], mb_substr($data['title'], 0, 150),
             $data['body'] === null ? null : mb_substr($data['body'], 0, 500), $data['link']]
        );
    }
}
