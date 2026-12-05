<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\Pipeline;

/**
 * Minimal router: maps "METHOD /path/{id}" to [ControllerClass, 'method'].
 *
 *   $router->get('/api/v1/terms/{id}', [TermController::class, 'show'], ['auth' => true]);
 *
 * Options per route:
 *   auth => true          must be logged in (401 for API, redirect to /login for pages)
 *   csrf => false         skip CSRF check (only for safe endpoints; default is ON for
 *                         every POST/PUT/PATCH/DELETE made with the login cookie)
 *   permission => 'x.y'   role permission checked before the controller runs
 *
 * The checks themselves are middleware Decorators (app/Middleware), wrapped
 * around the controller by Pipeline::build(): Logger, RateLimit, ApiKey, Auth,
 * Role, Csrf.
 *
 * {id} and any param ending in "Id" only match digits; other params match one path segment.
 */
final class Router
{
    private array $routes = [];
    private string $prefix = '';
    private array $groupOptions = [];

    public function get(string $path, array $handler, array $options = []): void
    {
        $this->add('GET', $path, $handler, $options);
    }

    public function post(string $path, array $handler, array $options = []): void
    {
        $this->add('POST', $path, $handler, $options);
    }

    public function put(string $path, array $handler, array $options = []): void
    {
        $this->add('PUT', $path, $handler, $options);
        $this->add('PATCH', $path, $handler, $options); // PATCH behaves like a partial PUT
    }

    public function delete(string $path, array $handler, array $options = []): void
    {
        $this->add('DELETE', $path, $handler, $options);
    }

    /** Standard REST resource: index, show, store, update, destroy. */
    public function resource(string $path, string $controller, array $options = []): void
    {
        $this->get($path, [$controller, 'index'], $options);
        $this->get("$path/{id}", [$controller, 'show'], $options);
        $this->post($path, [$controller, 'store'], $options);
        $this->put("$path/{id}", [$controller, 'update'], $options);
        $this->delete("$path/{id}", [$controller, 'destroy'], $options);
    }

    /** Routes registered inside $routes() share a URL prefix and options. */
    public function group(string $prefix, array $options, callable $routes): void
    {
        [$oldPrefix, $oldOptions] = [$this->prefix, $this->groupOptions];
        $this->prefix .= $prefix;
        $this->groupOptions = array_merge($this->groupOptions, $options);
        $routes($this);
        [$this->prefix, $this->groupOptions] = [$oldPrefix, $oldOptions];
    }

    private function add(string $method, string $path, array $handler, array $options): void
    {
        $full = rtrim($this->prefix . $path, '/') ?: '/';
        $regex = preg_replace_callback('/\{(\w+)\}/', static function (array $m): string {
            $isNumeric = $m[1] === 'id' || str_ends_with($m[1], 'Id');
            return '(?P<' . $m[1] . '>' . ($isNumeric ? '\d+' : '[^/]+') . ')';
        }, $full);

        $this->routes[] = [
            'method'  => $method,
            'regex'   => '#^' . $regex . '$#',
            'handler' => $handler,
            'options' => array_merge(['auth' => false, 'csrf' => true], $this->groupOptions, $options),
        ];
    }

    public function dispatch(Request $request): void
    {
        $path = $request->path();
        $method = $request->method();
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method && !($method === 'HEAD' && $route['method'] === 'GET')) {
                continue;
            }

            // Named parts of the path ({id}) are passed to the controller method as arguments.
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            Pipeline::build($route['handler'], $params, $route['options'])->handle($request);
            return;
        }

        throw $pathMatched
            ? new HttpException(405, "Method $method is not allowed for this URL.")
            : new HttpException(404, 'Page or endpoint not found.');
    }
}
