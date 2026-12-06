<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\User;
use App\Domain\UserFactory;

/**
 * API keys for the REST API (CLAUDE.md §12, final requirement #3).
 *
 *  - The full key looks like "space_<random>" and is shown ONCE when created.
 *  - Only its SHA-256 hash is stored (like a password), plus the first 12
 *    characters so the admin can tell keys apart in the list.
 *  - A key acts as a user (their roles apply) and is limited by scopes such as
 *    ["rooms:read","reservations:write"], ["rooms:*"] or ["*"].
 *  - Revoked or expired keys are refused (401 INVALID_API_KEY).
 */
final class ApiKeyService
{
    /** Modules a scope can name (first part of the path after /api/v1). */
    public const MODULES = [
        'me', 'terms', 'pre-electives', 'sections', 'subjects', 'offerings', 'meeting-slots', 'join-requests', 'enrollments',
        'users', 'attendance-sessions', 'attendance-records', 'students', 'faculty', 'settings', 'audit-logs',
        'rooms', 'reservations', 'queue', 'overwrites', 'slot-locks', 'slot-changes', 'slot-releases', 'blocked-dates',
        'petitions', 'approvals', 'notifications', 'announcements', 'reports', 'api-keys', 'imports', 'exports', 'integrations',
    ];

    /** Creates a key; returns the row plus the plain key (shown only now). */
    public static function create(User $admin, array $data): array
    {
        $scopes = array_values(array_unique(array_map('strtolower', $data['scopes'] ?? ['*'])));
        foreach ($scopes as $scope) {
            if ($scope === '*') {
                continue;
            }
            [$module, $level] = array_pad(explode(':', $scope, 2), 2, '');
            if (!in_array($module, self::MODULES, true) || !in_array($level, ['read', 'write', '*'], true)) {
                throw new ValidationException(['scopes' => ["Unknown scope \"$scope\". Use module:read, module:write, module:* or *."]]);
            }
        }
        $userId = (int) ($data['user_id'] ?? $admin->id);
        if (!Database::getInstance()->fetchValue("SELECT 1 FROM users WHERE id = ? AND status = 'ACTIVE'", [$userId])) {
            throw new ValidationException(['user_id' => ['Unknown or disabled user.']]);
        }
        $plain = 'space_' . bin2hex(random_bytes(24));
        $id = Database::getInstance()->insert(
            'INSERT INTO api_keys (user_id, name, key_prefix, key_hash, scopes, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$userId, $data['name'], substr($plain, 0, 12), hash('sha256', $plain), json_encode($scopes), $data['expires_at'] ?? null, $admin->id]
        );
        AuditLogger::log(AuditLogger::API_KEY_CREATE, 'api_key', $id, ['user_id' => $userId, 'scopes' => $scopes]);
        return self::find($id) + ['key' => $plain, 'warning' => 'Copy this key now. It will not be shown again.'];
    }

    /** [row, User] for a valid key, else null. Also records last use. */
    public static function authenticate(string $plain): ?array
    {
        $db = Database::getInstance();
        $row = $db->fetch(
            'SELECT * FROM api_keys WHERE key_hash = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())',
            [hash('sha256', $plain)]
        );
        if ($row === null) {
            return null;
        }
        $user = UserFactory::fromId((int) $row['user_id']);
        if ($user === null || $user->row['status'] !== 'ACTIVE') {
            return null;
        }
        $db->execute('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?', [$row['id']]);
        $row['scopes'] = json_decode($row['scopes'], true) ?: [];
        return [$row, $user];
    }

    public static function revoke(int $id): array
    {
        $db = Database::getInstance();
        $db->fetch('SELECT id FROM api_keys WHERE id = ?', [$id]) ?? throw HttpException::notFound('API key');
        $db->execute('UPDATE api_keys SET revoked_at = COALESCE(revoked_at, NOW()) WHERE id = ?', [$id]);
        AuditLogger::log(AuditLogger::API_KEY_REVOKE, 'api_key', $id);
        return self::find($id);
    }

    public static function list(): array
    {
        return array_map([self::class, 'present'], Database::getInstance()->fetchAll(
            'SELECT k.*, u.email FROM api_keys k JOIN users u ON u.id = k.user_id ORDER BY k.id DESC'
        ));
    }

    public static function find(int $id): array
    {
        $row = Database::getInstance()->fetch('SELECT k.*, u.email FROM api_keys k JOIN users u ON u.id = k.user_id WHERE k.id = ?', [$id])
            ?? throw HttpException::notFound('API key');
        return self::present($row);
    }

    /** Never returns the hash. */
    private static function present(array $k): array
    {
        return [
            'id' => (int) $k['id'], 'name' => $k['name'], 'key_prefix' => $k['key_prefix'],
            'user' => ['id' => (int) $k['user_id'], 'email' => $k['email']],
            'scopes' => is_array($k['scopes']) ? $k['scopes'] : (json_decode($k['scopes'], true) ?: []),
            'status' => $k['revoked_at'] !== null ? 'REVOKED' : (($k['expires_at'] !== null && strtotime($k['expires_at']) < time()) ? 'EXPIRED' : 'ACTIVE'),
            'last_used_at' => $k['last_used_at'], 'expires_at' => $k['expires_at'], 'revoked_at' => $k['revoked_at'], 'created_at' => $k['created_at'],
        ];
    }
}
