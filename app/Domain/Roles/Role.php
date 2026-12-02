<?php

declare(strict_types=1);

namespace App\Domain\Roles;

/**
 * Base class of every role. The rest of the system only ever talks to
 * this abstract type ("does this role have permission X?"), never to
 * the concrete classes — that is what lets UserFactory decide which
 * concrete class to create.
 *
 * Permissions are coarse ("can this KIND of user confirm join requests?").
 * Ownership is checked separately in the services ("is this user the
 * adviser/teacher/mayor of THIS section?").
 */
abstract class Role
{
    /** Role code as stored in roles.code, e.g. "FACULTY". */
    abstract public function code(): string;

    /** Human-readable label. */
    abstract public function label(): string;

    /** @return string[] permission names; "*" means everything. */
    abstract public function permissions(): array;

    /** Where this role lands after login (used by the front-end). */
    abstract public function dashboard(): string;

    public function can(string $permission): bool
    {
        $perms = $this->permissions();
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public function toArray(): array
    {
        return ['code' => $this->code(), 'label' => $this->label(), 'dashboard' => $this->dashboard()];
    }
}
