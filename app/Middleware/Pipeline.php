<?php

declare(strict_types=1);

namespace App\Middleware;

/**
 * Builds the decorator chain for one route, innermost first:
 *   ControllerHandler -> Csrf -> Role -> Auth -> ApiKey -> RateLimit -> Housekeeping -> Logger
 * so a request passes Logger first and reaches the controller last.
 */
final class Pipeline
{
    /** Outermost last in this list. */
    private const LAYERS = [
        CsrfMiddleware::class,
        RoleMiddleware::class,
        AuthMiddleware::class,
        ApiKeyMiddleware::class,
        RateLimitMiddleware::class,
        HousekeepingMiddleware::class,
        LoggerMiddleware::class,
    ];

    public static function build(array $handler, array $params, array $options): Handler
    {
        $chain = new ControllerHandler($handler, $params);
        foreach (self::LAYERS as $layer) {
            $chain = new $layer($chain, $options); // wrap the previous handler (Decorator)
        }
        return $chain;
    }
}
