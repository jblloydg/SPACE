<?php

declare(strict_types=1);

/**
 * Global helper functions (loaded by app/bootstrap.php).
 */

/** Escape for HTML output. ALWAYS use when printing user data in a view: <?= e($name) ?> */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL inside the app, e.g. url('/login') -> /space/public/login on XAMPP. */
function url(string $path = '/'): string
{
    return \App\Core\View::url($path);
}
