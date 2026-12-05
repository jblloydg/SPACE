<?php

declare(strict_types=1);

/**
 * Loaded first by public/index.php: autoloader, .env, timezone, session.
 */

use App\Core\Env;
use App\Core\Session;

require __DIR__ . '/autoload.php';
require __DIR__ . '/helpers.php';

Env::load(__DIR__ . '/../.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'Asia/Manila'));

// Safety switch (CLAUDE.md §20-C): the dev-only login must be impossible in production.
if (Env::get('APP_ENV', 'production') === 'production' && Env::get('AUTH_DRIVER', 'google') === 'dev') {
    http_response_code(500);
    exit('Refusing to start: AUTH_DRIVER=dev is not allowed when APP_ENV=production.');
}

// Never show PHP errors to users in production; log them instead.
ini_set('display_errors', Env::isLocal() ? '1' : '0');
error_reporting(E_ALL);

Session::start();
