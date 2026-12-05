<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Services\AuditLogger;
use App\Services\NotificationService;

/**
 * /api/v1/announcements — shown on dashboards; Program Head and admin post them.
 *   GET    /announcements        current ones for my audience (?all=1 for managers: incl. expired/hidden)
 *   POST   /announcements        {"title","body","audience":"ALL|STUDENTS|FACULTY","expires_at"?,"notify"?:true}
 *   GET    /announcements/{id}
 *   PUT    /announcements/{id}
 *   DELETE /announcements/{id}   hides it
 */
final class AnnouncementController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        $db = Database::getInstance();
        if ($this->request->query('all') === '1' && $user->can('announcements.manage')) {
            $this->json($db->fetchAll('SELECT * FROM announcements ORDER BY published_at DESC LIMIT 200'));
            return;
        }
        $audiences = ['ALL'];
        if ($user->hasRole('STUDENT') || $user->hasRole('MAYOR')) {
            $audiences[] = 'STUDENTS';
        }
        if ($user->hasRole('FACULTY') || $user->isAdmin()) {
            $audiences[] = 'FACULTY';
        }
        $in = implode(',', array_fill(0, count($audiences), '?'));
        $this->json($db->fetchAll(
            "SELECT id, title, body, audience, published_at, expires_at FROM announcements
              WHERE deleted_at IS NULL AND published_at <= NOW() AND (expires_at IS NULL OR expires_at > NOW()) AND audience IN ($in)
              ORDER BY published_at DESC LIMIT 50",
            $audiences
        ));
    }

    public function show(string $id): void
    {
        $this->user();
        $this->json(Database::getInstance()->fetch('SELECT * FROM announcements WHERE id = ? AND deleted_at IS NULL', [(int) $id]) ?? throw HttpException::notFound('Announcement'));
    }

    public function store(): void
    {
        $user = $this->authorize('announcements.manage');
        $data = $this->validate([
            'title'      => 'required|string|max:150',
            'body'       => 'required|string|max:5000',
            'audience'   => 'nullable|in:ALL,STUDENTS,FACULTY',
            'expires_at' => 'nullable|date',
            'notify'     => 'nullable|bool',
        ]);
        $db = Database::getInstance();
        $id = $db->insert(
            'INSERT INTO announcements (title, body, audience, created_by, expires_at) VALUES (?, ?, ?, ?, ?)',
            [$data['title'], $data['body'], $data['audience'] ?? 'ALL', $user->id, $data['expires_at'] ?? null]
        );
        if (!empty($data['notify'])) {
            $roles = ['ALL' => "'STUDENT','FACULTY'", 'STUDENTS' => "'STUDENT'", 'FACULTY' => "'FACULTY'"][$data['audience'] ?? 'ALL'];
            $ids = array_column($db->fetchAll("SELECT DISTINCT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.code IN ($roles)"), 'user_id');
            NotificationService::notifyMany($ids, 'ANNOUNCEMENT', $data['title'], mb_substr($data['body'], 0, 200), "/announcements/$id");
        }
        AuditLogger::log(AuditLogger::CREATE, 'announcement', $id);
        $this->created($db->fetch('SELECT * FROM announcements WHERE id = ?', [$id]));
    }

    public function update(string $id): void
    {
        $this->authorize('announcements.manage');
        $data = $this->validate([
            'title'      => 'nullable|string|max:150',
            'body'       => 'nullable|string|max:5000',
            'audience'   => 'nullable|in:ALL,STUDENTS,FACULTY',
            'expires_at' => 'nullable|date',
        ]);
        $db = Database::getInstance();
        $db->fetch('SELECT id FROM announcements WHERE id = ?', [(int) $id]) ?? throw HttpException::notFound('Announcement');
        foreach ($data as $col => $value) {
            $db->execute("UPDATE announcements SET `$col` = ? WHERE id = ?", [$value, (int) $id]); // $col comes from the rule keys above
        }
        $this->json($db->fetch('SELECT * FROM announcements WHERE id = ?', [(int) $id]));
    }

    public function destroy(string $id): void
    {
        $this->authorize('announcements.manage');
        Database::getInstance()->execute('UPDATE announcements SET deleted_at = NOW() WHERE id = ?', [(int) $id]);
        $this->noContent();
    }
}
