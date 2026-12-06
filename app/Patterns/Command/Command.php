<?php

declare(strict_types=1);

namespace App\Patterns\Command;

use App\Domain\User;

/**
 * COMMAND PATTERN — an action stored as an object (and a database row) so it
 * can be looked at later and undone. Used for overwrites (CLAUDE.md §4.9, §9).
 */
interface Command
{
    /** Do the action; returns the stored record. */
    public function execute(): array;

    /** Reverse the action; returns the updated record. */
    public function undo(User $by, ?string $note = null): array;
}
