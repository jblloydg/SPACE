<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;

/** The centre of the chain: creates the controller and calls the action. */
final class ControllerHandler implements Handler
{
    public function __construct(private array $handler, private array $params)
    {
    }

    public function handle(Request $request): void
    {
        [$class, $action] = $this->handler;
        $controller = new $class($request);
        $controller->$action(...array_values($this->params));
    }
}
