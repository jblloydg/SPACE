<?php

declare(strict_types=1);

/**
 * Loads every routes file. One file per module lives in app/Routes/
 * (CLAUDE.md §16), so two people adding routes never edit the same file:
 *   app/Routes/web/*.php  -> web pages
 *   app/Routes/api/*.php  -> REST API, all under /api/v1 and login required
 */

use App\Core\Router;

return static function (Router $r): void {
    foreach (glob(__DIR__ . '/../app/Routes/web/*.php') as $file) {
        (require $file)($r);
    }
    $r->group('/api/v1', ['auth' => true], static function (Router $r): void {
        foreach (glob(__DIR__ . '/../app/Routes/api/*.php') as $file) {
            (require $file)($r);
        }
    });
};
