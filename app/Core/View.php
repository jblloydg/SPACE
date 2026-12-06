<?php

declare(strict_types=1);

namespace App\Core;

/** Renders PHP templates from app/Views and builds URLs that work inside a subfolder (XAMPP). */
final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layout/main'): void
    {
        $content = self::capture($template, $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        echo self::capture($layout, array_merge($data, ['content' => $content]));
    }

    private static function capture(string $template, array $data): string
    {
        $file = __DIR__ . '/../Views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $template");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    /** Base folder of public/index.php, e.g. "/space/public" on XAMPP, "" on php -S. */
    public static function basePath(): string
    {
        return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    }

    public static function url(string $path = '/'): string
    {
        return self::basePath() . '/' . ltrim($path, '/');
    }
}

