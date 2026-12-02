<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Env;
use App\Domain\Roles\Role;
use App\Services\NameFormatter;

/**
 * The logged-in person, holding one Role object per role they have.
 * Built by UserFactory — never with "new User" directly in controllers.
 */
final class User
{
    /** @param array<string, Role> $roles keyed by role code */
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly array $row,
        private array $roles,
        private ?string $activeRole,
        public readonly ?array $studentProfile = null,
    ) {
        if ($this->activeRole === null || !isset($this->roles[$this->activeRole])) {
            $this->activeRole = array_key_first($this->roles);
        }
    }

    /** @return array<string, Role> */
    public function roles(): array
    {
        return $this->roles;
    }

    public function roleCodes(): array
    {
        return array_keys($this->roles);
    }

    public function activeRole(): ?Role
    {
        return $this->activeRole === null ? null : $this->roles[$this->activeRole];
    }

    /**
     * Roles that count for permission checks.
     * STRICT_ACTIVE_ROLE=true  -> only the role the user switched to
     * STRICT_ACTIVE_ROLE=false -> every role the user holds (default)
     *
     * @return Role[]
     */
    private function effectiveRoles(): array
    {
        if (Env::bool('STRICT_ACTIVE_ROLE') && $this->activeRole() !== null) {
            return [$this->activeRole()];
        }
        return $this->roles;
    }

    public function hasRole(string $code): bool
    {
        foreach ($this->effectiveRoles() as $role) {
            if ($role->code() === $code) {
                return true;
            }
        }
        return false;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('ADMIN');
    }

    /** Coarse permission check, e.g. $user->can('offerings.claim'). */
    public function can(string $permission): bool
    {
        foreach ($this->effectiveRoles() as $role) {
            if ($role->can($permission)) {
                return true;
            }
        }
        return false;
    }

    public function isProfileComplete(): bool
    {
        return !empty($this->row['profile_completed_at']);
    }

    public function toArray(): array
    {
        return [
            'id'               => $this->id,
            'email'            => $this->email,
            'last_name'        => $this->row['last_name'],
            'first_name'       => $this->row['first_name'],
            'middle_name'      => $this->row['middle_name'],
            'no_middle_name'   => (bool) $this->row['no_middle_name'],
            'suffix'           => $this->row['suffix'],
            'name_last_first'  => NameFormatter::lastFirst($this->row),
            'name_first_last'  => NameFormatter::firstLast($this->row),
            'avatar_url'       => $this->row['avatar_url'],
            'status'           => $this->row['status'],
            'profile_complete' => $this->isProfileComplete(),
            'roles'            => array_values(array_map(static fn (Role $r) => $r->toArray(), $this->roles)),
            'active_role'      => $this->activeRole()?->code(),
            'student_profile'  => $this->studentProfile,
        ];
    }
}
