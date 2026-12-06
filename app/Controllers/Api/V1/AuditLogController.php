<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;

/** GET /api/v1/audit-logs ?action= ?entity_type= ?entity_id= ?actor_id= ?page= */
final class AuditLogController extends Controller
{
    public function index(): void
    {
        $this->authorize('audit.view');
        $q = $this->query();
        $where = [];
        $params = [];
        foreach (['action' => 'a.action', 'entity_type' => 'a.entity_type', 'entity_id' => 'a.entity_id', 'actor_id' => 'a.actor_id'] as $key => $col) {
            if (isset($q[$key]) && $q[$key] !== '') {
                $where[] = "$col = ?";
                $params[] = $q[$key];
            }
        }
        $perPage = min(100, max(1, (int) ($q['per_page'] ?? 50)));
        $offset = (max(1, (int) ($q['page'] ?? 1)) - 1) * $perPage;
        $rows = Database::getInstance()->fetchAll(
            "SELECT a.*, CONCAT_WS(', ', u.last_name, u.first_name) AS actor_name
               FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY a.id DESC LIMIT $perPage OFFSET $offset",
            $params
        );
        foreach ($rows as &$row) {
            $row['details'] = $row['details'] === null ? null : json_decode($row['details'], true);
        }
        $this->json($rows);
    }
}
