<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;

/**
 * Something that handles a request: the controller action at the centre, or a
 * middleware wrapped around it (DECORATOR PATTERN, CLAUDE.md §9).
 */
interface Handler
{
    public function handle(Request $request): void;
}
