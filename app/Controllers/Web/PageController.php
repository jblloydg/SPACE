<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\View;

/**
 * Serves the front end's pages, so the front-end pair only adds view files
 * (CLAUDE.md §22: they own app/Views/**, not the routes).
 *
 *   /student, /mayor, /faculty, /adviser, /program-head, /admin
 *       -> app/Views/pages/<area>/dashboard.php      (only for users who hold that role)
 *   /<area>/<page>          -> app/Views/pages/<area>/<page>.php
 *   /app/<page>             -> app/Views/pages/app/<page>.php   (any logged-in user:
 *                              rooms, notifications, settings, …)
 *
 * A page that does not exist yet answers 404. Ids go in the query string
 * (/app/room?id=3); the page's JavaScript reads them and calls /api/v1.
 * The layout is app/Views/layout/app.php once the front end adds it
 * (layout/main.php until then).
 */
final class PageController extends Controller
{
    /** URL area => role the user must hold. */
    public const AREAS = [
        'student'      => 'STUDENT',
        'mayor'        => 'MAYOR',
        'faculty'      => 'FACULTY',
        'adviser'      => 'BATCH_ADVISER',
        'program-head' => 'PROGRAM_HEAD',
        'admin'        => 'ADMIN',
        'app'          => null, // shared pages: login only
    ];

    /** GET /<area> */
    public function dashboard(): void
    {
        $this->render($this->area(), 'dashboard');
    }

    /** GET /<area>/{page} */
    public function show(string $page): void
    {
        $this->render($this->area(), $page);
    }

    /**
     * Where to send a user after login: the dashboard of their active role
     * once the front end has made it, otherwise the session/cookie demo page.
     */
    public static function homeFor($user): string
    {
        $dashboard = $user->activeRole()?->dashboard();
        $area = $dashboard === null ? null : ltrim($dashboard, '/');
        if ($area !== null && isset(self::AREAS[$area]) && is_file(self::file($area, 'dashboard'))) {
            return $dashboard;
        }
        return '/demo/state';
    }

    private function area(): string
    {
        // The first path segment, e.g. "/program-head/approvals" -> "program-head".
        return explode('/', trim($this->request->path(), '/'))[0];
    }

    private function render(string $area, string $page): void
    {
        $user = Auth::require();
        if (!array_key_exists($area, self::AREAS) || !preg_match('/^[a-z0-9-]{1,40}$/', $page)) {
            throw HttpException::notFound('Page');
        }
        $role = self::AREAS[$area];
        if ($role !== null && !$user->hasRole($role)) {
            throw HttpException::forbidden('This page is for another role.');
        }
        if (!is_file(self::file($area, $page))) {
            throw HttpException::notFound('Page');
        }
        $layout = is_file(__DIR__ . '/../../Views/layout/app.php') ? 'layout/app' : 'layout/main';
        View::render("pages/$area/$page", [
            'user'      => $user,
            'area'      => $area,
            'page'      => $page,
            'csrfToken' => Csrf::token(),
        ], $layout);
    }

    private static function file(string $area, string $page): string
    {
        return __DIR__ . "/../../Views/pages/$area/$page.php";
    }
}
