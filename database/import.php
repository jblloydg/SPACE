<?php

declare(strict_types=1);

/**
 * Imports the data-gathering CSVs (see database/import/templates/README.md).
 *
 *   php database/import.php rooms    path/to/rooms.csv
 *   php database/import.php schedule path/to/schedule.csv [--strict]
 *   php database/import.php schedule --sheets [--strict]        (Google Sheet / fake sheet)
 *
 * The work is done by App\Services\ImportService (also used by POST /api/v1/imports/{type}).
 * Each new weekly class gets the API's clash check: a WARNING with its row
 * number, or a stop with --strict. One transaction: a bad row saves nothing.
 */

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
require __DIR__ . '/../app/autoload.php';

use App\Core\Env;
use App\Services\ImportService;

Env::load(__DIR__ . '/../.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'Asia/Manila')); // same clock as the web app (XAMPP's php.ini says Europe/Berlin)
[$type, $file] = [$argv[1] ?? '', $argv[2] ?? ''];
$strict = in_array('--strict', $argv, true);
$fromSheets = in_array('--sheets', $argv, true);
if (!in_array($type, ImportService::TYPES, true) || (!$fromSheets && !is_file($file))) {
    exit("Usage: php database/import.php rooms|schedule file.csv [--strict]\n       php database/import.php rooms|schedule --sheets [--strict]\n");
}

try {
    $rows = $fromSheets ? ImportService::rowsFromSheet($type) : ImportService::rowsFromCsv((string) file_get_contents($file));
    $result = ImportService::import($type, $rows, $strict);
    foreach ($result['warnings'] as $w) {
        echo "$w\n";
    }
    echo "Imported {$result['imported']} $type row(s)" . ($result['warnings'] ? ' with ' . count($result['warnings']) . ' clash warning(s).' : '.') . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Import failed, nothing saved. ' . $e->getMessage() . "\n");
    exit(1);
}
