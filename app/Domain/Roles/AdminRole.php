<?php

declare(strict_types=1);

namespace App\Domain\Roles;

class AdminRole extends Role
{
    public function code(): string
    {
        return 'ADMIN';
    }

    public function label(): string
    {
        return 'Admin';
    }

    public function permissions(): array
    {
        return ['*']; // everything
    }

    public function dashboard(): string
    {
        return '/admin';
    }
}
