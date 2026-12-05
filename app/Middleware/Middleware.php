<?php

declare(strict_types=1);

namespace App\Middleware;

/**
 * DECORATOR PATTERN — every middleware wraps another Handler and adds one job
 * before (or after) passing the request on:
 *
 *   Logger( Housekeeping( RateLimit( ApiKey( Auth( Role( Csrf( ControllerHandler )))))))
 *
 * Each layer has the same interface as the thing it wraps, so layers can be
 * added, removed or reordered without touching the controllers. The chain is
 * built per route by Pipeline::build() from the route's options.
 */
abstract class Middleware implements Handler
{
    public function __construct(protected Handler $next, protected array $options = [])
    {
    }
}
