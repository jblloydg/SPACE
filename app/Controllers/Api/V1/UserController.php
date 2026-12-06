<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Env;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Domain\UserFactory;
use App\Models\UserModel;
use App\Services\AuditLogger;
use App\Services\ProfileService;

/**
 * /api/v1/users
 * Admin pre-registers staff (email + roles) so their first Google login
 * already has the right roles. Students usually self-register by logging in.
 * DELETE disables the account (keeps history) instead of erasing it.
 */
final class UserController extends Controller
{
    /** ?role=FACULTY ?status=ACTIVE ?q=... */
    public function index(): void
    {
        $this->authorize('users.view');
        $q = $this->query();
        $where = '';
        $params = [];
        if (!empty($q['role'])) {
            $where = 'EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = t.id AND r.code = ?)';
            $params[] = strtoupper((string) $q['role']);
        }
        [$rows, $meta] = UserModel::list($q, $where, $params);
        $this->json($rows, 200, $meta);
    }

    public function show(string $id): void
    {
        $user = $this->user();
        if ((int) $id !== $user->id && !$user->can('users.view')) {
            throw HttpException::forbidden();
        }
        $this->json(UserModel::findOrFail((int) $id, 'User'));
    }

    public function store(): void
    {
        $admin = $this->authorize('users.manage');
        $domain = strtolower((string) Env::get('SCHOOL_EMAIL_DOMAIN'));
        $data = $this->validate([
            'email'          => 'required|email|max:255|unique:users,email',
            'last_name'      => 'nullable|string|max:100',
            'first_name'     => 'nullable|string|max:100',
            'middle_name'    => 'nullable|string|max:100',
            'no_middle_name' => 'nullable|bool',
            'suffix'         => 'nullable|in:' . implode(',', ProfileService::SUFFIXES),
            'roles'          => 'required|array',
        ]);
        $data['email'] = strtolower($data['email']);
        if (!str_ends_with($data['email'], '@' . $domain)) {
            throw new ValidationException(['email' => ["Must be an @$domain address."]]);
        }
        $roles = $this->cleanRoles($data['roles']);
        unset($data['roles']);
        if (!empty($data['no_middle_name'])) {
            $data['middle_name'] = null;
        }

        $id = Database::getInstance()->transaction(function () use ($data, $roles, $admin) {
            $id = UserModel::create($data);
            UserModel::syncRoles($id, $roles, $admin->id);
            AuditLogger::log(AuditLogger::CREATE, 'user', $id, ['email' => $data['email'], 'roles' => $roles]);
            return $id;
        });
        $this->created(UserModel::find($id));
    }

    public function update(string $id): void
    {
        $admin = $this->authorize('users.manage');
        UserModel::findOrFail((int) $id, 'User');
        $data = $this->validate([
            'last_name'      => 'nullable|string|max:100',
            'first_name'     => 'nullable|string|max:100',
            'middle_name'    => 'nullable|string|max:100',
            'no_middle_name' => 'nullable|bool',
            'suffix'         => 'nullable|in:' . implode(',', ProfileService::SUFFIXES),
            'status'         => 'nullable|in:ACTIVE,DISABLED',
        ]);
        if ((int) $id === $admin->id && ($data['status'] ?? 'ACTIVE') !== 'ACTIVE') {
            throw HttpException::conflict('You cannot disable your own account.');
        }
        if (!empty($data['no_middle_name'])) {
            $data['middle_name'] = null;
        }
        UserModel::update((int) $id, $data);
        if (($data['status'] ?? null) === 'DISABLED') {
            Database::getInstance()->execute('DELETE FROM remember_tokens WHERE user_id = ?', [(int) $id]);
        }
        AuditLogger::log(AuditLogger::UPDATE, 'user', (int) $id, $data);
        $this->json(UserModel::find((int) $id));
    }

    /** Disable (soft delete). */
    public function destroy(string $id): void
    {
        $admin = $this->authorize('users.manage');
        UserModel::findOrFail((int) $id, 'User');
        if ((int) $id === $admin->id) {
            throw HttpException::conflict('You cannot disable your own account.');
        }
        UserModel::update((int) $id, ['status' => 'DISABLED']);
        Database::getInstance()->execute('DELETE FROM remember_tokens WHERE user_id = ?', [(int) $id]);
        AuditLogger::log(AuditLogger::DELETE, 'user', (int) $id, ['status' => 'DISABLED']);
        $this->noContent();
    }

    /** PUT /users/{id}/roles {"roles": ["FACULTY","BATCH_ADVISER"]} */
    public function updateRoles(string $id): void
    {
        $admin = $this->authorize('users.manage');
        $target = UserModel::findOrFail((int) $id, 'User');
        $roles = $this->cleanRoles($this->validate(['roles' => 'required|array'], false)['roles']);
        if ((int) $id === $admin->id && !in_array('ADMIN', $roles, true)) {
            throw HttpException::conflict('You cannot remove your own Admin role.');
        }
        UserModel::syncRoles((int) $id, $roles, $admin->id);
        if (!in_array('MAYOR', $roles, true)) {
            // No longer a mayor: their sections have no mayor until a new one is set.
            \App\Core\Database::getInstance()->execute('UPDATE sections SET mayor_id = NULL WHERE mayor_id = ?', [(int) $id]);
        }
        AuditLogger::log(AuditLogger::ROLE_CHANGE, 'user', (int) $id, [
            'from' => $target['roles'] ? explode(',', $target['roles']) : [],
            'to'   => $roles,
        ]);
        $this->json(UserModel::find((int) $id));
    }

    private function cleanRoles(array $roles): array
    {
        $roles = array_values(array_unique(array_map(static fn ($r) => strtoupper((string) $r), $roles)));
        $invalid = array_diff($roles, UserFactory::roleCodes());
        if ($roles === [] || $invalid !== []) {
            throw new ValidationException(['roles' => ['Valid roles: ' . implode(', ', UserFactory::roleCodes())]]);
        }
        return $roles;
    }
}
