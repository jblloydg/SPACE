<?php

declare(strict_types=1);

/**
 * Copies public holidays into blocked_dates (source NAGER), like the admin's
 * "Sync holidays" button (POST /api/v1/blocked-dates/sync).
 *
 *   php database/sync_holidays.php            this year and next
 *   php database/sync_holidays.php 2027
 *
 * HOLIDAY_DRIVER=nager uses Nager.Date (internet); fake uses the built-in PH list.
 */

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
require __DIR__ . '/../app/autoload.php';

use App\Core\Database;
use App\Core\Env;
use App\Domain\UserFactory;
use App\Services\BlockedDateService;

Env::load(__DIR__ . '/../.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'Asia/Manila'));

$years = isset($argv[1]) ? [(int) $argv[1]] : [(int) date('Y'), (int) date('Y') + 1];
$adminId = Database::getInstance()->fetchValue(
    "SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.code = 'ADMIN' ORDER BY ur.user_id LIMIT 1"
);
$admin = $adminId ? UserFactory::fromId((int) $adminId) : null;
if ($admin === null) {
    fwrite(STDERR, "No admin account found (run the seed first).\n");
    exit(1);
}
try {
    foreach ($years as $year) {
        $r = BlockedDateService::syncHolidays($admin, $year);
        echo "$year: {$r['found']} holidays, {$r['added']} added, {$r['already_there']} already there.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Holiday sync failed: ' . $e->getMessage() . "\n");
    exit(1);
}
