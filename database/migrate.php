<?php

declare(strict_types=1);

/**
 * Migration runner (CLI only).
 *
 *   php database/migrate.php                 run new migrations
 *   php database/migrate.php --fresh         DROP the database, recreate, run all
 *   php database/migrate.php --fresh --seed  ...and load seed data
 *   php database/migrate.php --seed          load seed data only
 *
 * Executed migrations are recorded in the `migrations` table so each file
 * runs only once.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require __DIR__ . '/../app/autoload.php';

use App\Core\Env;

Env::load(__DIR__ . '/../.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'Asia/Manila')); // same clock as the web app (XAMPP's php.ini says Europe/Berlin)

$args   = array_slice($argv, 1);
$fresh  = in_array('--fresh', $args, true);
$seed   = in_array('--seed', $args, true);
$dbName = Env::get('DB_DATABASE', 'space');

if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    exit("Invalid DB_DATABASE.\n");
}

// Connect WITHOUT a database first so we can create/drop it.
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8mb4', Env::get('DB_HOST', '127.0.0.1'), Env::get('DB_PORT', '3306')),
    Env::get('DB_USERNAME', 'root'),
    Env::get('DB_PASSWORD', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

if ($fresh) {
    echo "Dropping database `$dbName`...\n";
    $pdo->exec("DROP DATABASE IF EXISTS `$dbName`");
}
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$dbName`");
$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
    filename VARCHAR(255) PRIMARY KEY,
    ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB');

/** Splits a .sql file into single statements (our files contain no procedures/triggers). */
function sqlStatements(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql); // drop comment lines
    return array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql)));
}

function runFile(PDO $pdo, string $file, array $replace = []): void
{
    $sql = strtr(file_get_contents($file), $replace);
    foreach (sqlStatements($sql) as $statement) {
        try {
            $pdo->exec($statement);
        } catch (PDOException $e) {
            fwrite(STDERR, "\nFAILED in " . basename($file) . ":\n" . substr($statement, 0, 400) . "\n" . $e->getMessage() . "\n");
            exit(1);
        }
    }
}

$done = $pdo->query('SELECT filename FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);

foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $done, true)) {
        continue;
    }
    echo "Migrating  $name\n";
    runFile($pdo, $file);
    $pdo->prepare('INSERT INTO migrations (filename) VALUES (?)')->execute([$name]);
}

if ($seed) {
    $domain = Env::get('SCHOOL_EMAIL_DOMAIN', 'school.edu.ph');
    $seeds = glob(__DIR__ . '/seeds/*.sql');
    sort($seeds);
    foreach ($seeds as $file) {
        echo 'Seeding    ' . basename($file) . "\n";
        runFile($pdo, $file, ['{{SCHOOL_EMAIL_DOMAIN}}' => $domain]);
    }
}

// Tracing numbers for rows inserted by seeds/imports without one (RM-0001, SUBJ-0001).
$pdo->exec("UPDATE rooms SET room_no = CONCAT('RM-', LPAD(id, 4, '0')) WHERE room_no IS NULL");
$pdo->exec("UPDATE subjects SET subject_no = CONCAT('SUBJ-', LPAD(id, 4, '0')) WHERE subject_no IS NULL");

echo "Done.\n";
