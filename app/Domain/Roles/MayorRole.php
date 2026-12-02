<?php

declare(strict_types=1);

namespace App\Domain\Roles;

/** A mayor is a student with one extra power: confirming joins for THEIR section. */
class MayorRole extends StudentRole
{
    public function code(): string
    {
        return 'MAYOR';
    }

    public function label(): string
    {
        return 'Mayor';
    }

    public function permissions(): array
    {
        // Inherit every student permission, then add one.
        // Note: NO "enrollments.remove" — mayors may confirm but not remove.
        return array_merge(parent::permissions(), ['joins.confirm']);
    }

    public function dashboard(): string
    {
        return '/mayor';
    }
}
