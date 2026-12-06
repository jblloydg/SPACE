<?php

declare(strict_types=1);

/**
 * FRONT CONTROLLER — every request enters here (see .htaccess).
 * It boots the app, routes the request, and converts any error into a
 * clean JSON (API) or HTML (pages) response.
 */

use App\Core\Env;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

// php -S: let the built-in server serve real files (css, images) directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require __DIR__ . '/../app/bootstrap.php';

$request = null;
try {
    $request = new Request();
    $router = new Router();
    (require __DIR__ . '/../config/routes.php')($router);
    $router->dispatch($request);
} catch (HttpException $e) {
    respondError($request, $e->getMessage(), $e->status(), $e->details(), $e->errorCode());
} catch (PDOException $e) {
    // Turn common MySQL constraint errors into friendly HTTP answers.
    [$status, $message] = match ((int) ($e->errorInfo[1] ?? 0)) {
        1062    => [409, 'That record already exists (duplicate value).'],
        1205,
        1213    => [409, 'Someone else changed this at the same moment. Please try again.'],
        1451    => [409, 'This record is still used by other records, so it cannot be deleted.'],
        1452    => [422, 'A referenced record does not exist.'],
        3819    => [422, 'The data breaks a database rule (check constraint).'],
        default => [500, 'Database error.'],
    };
    error_log($e->getMessage());
    respondError($request, $message, $status, Env::isLocal() ? ['sql' => $e->getMessage()] : []);
} catch (Throwable $e) {
    error_log((string) $e);
    respondError($request, 'Something went wrong on the server.', 500, Env::isLocal() ? ['exception' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()] : []);
}

function respondError(?Request $request, string $message, int $status, array $details = [], ?string $code = null): void
{
    if ($request === null || $request->isApi() || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        Response::error($message, $status, $details, $code);
        return;
    }
    http_response_code($status);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Error ' . $status . '</title>'
       . '<body style="font-family:system-ui;max-width:640px;margin:40px auto">'
       . '<h1>' . $status . '</h1><p>' . e($message) . '</p><p><a href="' . e(url('/login')) . '">Back to SPACE</a></p>';
}
