<?php

declare(strict_types=1);

namespace App\Adapters;

/** Fakes write what they would have done to storage/logs/<name>.log (CLAUDE.md §20-B.3). */
final class FakeLog
{
    public static function write(string $name, string $line): void
    {
        $dir = __DIR__ . '/../../storage/logs';
        @mkdir($dir, 0777, true);
        @file_put_contents("$dir/$name.log", date('Y-m-d H:i:s') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
    }
}
