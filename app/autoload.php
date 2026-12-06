<?php

declare(strict_types=1);

/**
 * Loads Composer's autoloader. If "composer install" has not been run yet
 * (common on a fresh XAMPP setup), falls back to a tiny PSR-4 autoloader
 * that maps App\Foo\Bar to app/Foo/Bar.php — the same rule composer.json uses.
 */
$composer = __DIR__ . '/../vendor/autoload.php';

if (is_file($composer)) {
    require $composer;
    return;
}

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
