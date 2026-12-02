<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Auth;

/**
 * Minimal router: maps "METHOD /path/{id}" to [ControllerClass, 'method'].
 *
 *   $router->get('/api/v1/terms/{id}', [TermController::class, 'show'], ['auth' => true]);
 *
 * Options per route:
 *   auth => true   must be logged in (401 for API, redirect to /login for pages)
 *   csrf => false  skip CSRF check (only for safe endpoints; default is ON for
 *                  every POST/PUT/PATCH/DELETE)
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

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $request->setRouteParams($params);
            $this->runMiddleware($request, $route['options']);

            [$class, $action] = $route['handler'];
            $controller = new $class($request);
            $controller->$action(...array_values($params));
            return;
        }

        throw $pathMatched
            ? new HttpException(405, "Method $method is not allowed for this URL.")
            : new HttpException(404, 'Page or endpoint not found.');
    }

    private function runMiddleware(Request $request, array $options): void
    {
        // 1. Authentication
        if ($options['auth'] && Auth::user() === null) {
            if ($request->isApi()) {
                throw new HttpException(401, 'Please log in first.');
            }
            Session::flash('info', 'Please log in first.');
            Response::redirect('/login');
            exit;
        }

        // 2. CSRF on state-changing requests
        $unsafe = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        if ($unsafe && $options['csrf']) {
            Csrf::verify($request);
        }
    }
}
