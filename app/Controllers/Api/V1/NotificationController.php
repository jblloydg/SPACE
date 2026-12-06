<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;

/**
 * /api/v1/notifications — the in-app bell (only your own).
 *   GET    /notifications            ?unread=1   meta.unread = count for the badge
 *   POST   /notifications/{id}/read
 *   POST   /notifications/read-all
 *   DELETE /notifications/{id}
 */
final class NotificationController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        $db = Database::getInstance();
        $sql = 'SELECT id, type, title, body, link, read_at, created_at FROM notifications WHERE user_id = ?';
        if ($this->request->query('unread') === '1') {
            $sql .= ' AND read_at IS NULL';
        }
        $rows = $db->fetchAll($sql . ' ORDER BY id DESC LIMIT 100', [$user->id]);
        $unread = (int) $db->fetchValue('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user->id]);
        $this->json($rows, 200, ['unread' => $unread]);
    }

    public function read(string $id): void
    {
        $user = $this->user();
        $n = Database::getInstance()->execute('UPDATE notifications SET read_at = COALESCE(read_at, NOW()) WHERE id = ? AND user_id = ?', [(int) $id, $user->id]);
        if ($n === 0 && !Database::getInstance()->fetchValue('SELECT 1 FROM notifications WHERE id = ? AND user_id = ?', [(int) $id, $user->id])) {
            throw HttpException::notFound('Notification');
        }
        $this->json(['id' => (int) $id, 'read' => true]);
    }

    public function readAll(): void
    {
        $user = $this->user();
        $n = Database::getInstance()->execute('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$user->id]);
        $this->json(['marked' => $n]);
    }

    public function destroy(string $id): void
    {
        $user = $this->user();
        Database::getInstance()->execute('DELETE FROM notifications WHERE id = ? AND user_id = ?', [(int) $id, $user->id]);
        $this->noContent();
    }
}
