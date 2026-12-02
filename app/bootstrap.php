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

// Never show PHP errors to users in production; log them instead.
ini_set('display_errors', Env::isLocal() ? '1' : '0');
error_reporting(E_ALL);

Session::start();
