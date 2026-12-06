<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Database — SINGLETON PATTERN
 * -----------------------------------------------------------------
 * Problem:  every model/service needs a database connection, but
 *           opening a new PDO connection per query is slow and can
 *           exhaust MySQL's connection limit.
 * Solution: guarantee there is exactly ONE Database object (and so one
 *           PDO connection) per request, reachable from anywhere through
 *           Database::getInstance().
 *
 * The three ingredients of a Singleton:
 *   1. a private static property that holds the only instance
 *   2. a private constructor, so "new Database()" is impossible outside
 *   3. a public static getInstance() that creates it once, then reuses it
 * Cloning and unserializing are blocked too, so no second copy can sneak in.
 *
 * Every query helper below uses PREPARED STATEMENTS: the SQL text and the
 * user-supplied values travel to MySQL separately, so values can never be
 * interpreted as SQL (this is what prevents SQL injection).
 */
final class Database
{
    /** 1. The one and only instance. */
    private static ?Database $instance = null;

    private PDO $pdo;
    /** @var list<callable> jobs waiting for the current transaction to commit */
    private array $afterCommit = [];

    /** 2. Private constructor: only getInstance() may call it. */
    private function __construct()
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            Env::get('DB_HOST', '127.0.0.1'),
            Env::get('DB_PORT', '3306'),
            Env::get('DB_DATABASE', 'space')
        );

        $this->pdo = new PDO($dsn, Env::get('DB_USERNAME', 'root'), Env::get('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw on SQL errors
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows as ['column' => value]
            PDO::ATTR_EMULATE_PREPARES   => false,                  // use REAL server-side prepared statements
        ]);
        // MySQL's "now" must match PHP's (APP_TIMEZONE, default Asia/Manila), or CURDATE()
        // and date('Y-m-d') disagree around midnight. The offset follows PHP's zone.
        $this->pdo->exec("SET time_zone = '" . (new \DateTimeImmutable())->format('P') . "'");
    }

    /** 3. Global access point. Creates the object on first use (lazy). */
    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    /** Block copies: "clone $db" would create a second instance. */
    private function __clone()
    {
    }

    /** Block unserialize(): it would also create a second instance. */
    public function __wakeup(): void
    {
        throw new \LogicException('Cannot unserialize a singleton.');
    }

    /**
     * Prepare + execute in one call.
     * Use "?" or ":name" placeholders — never concatenate values into $sql.
     *
     *   $db->run('SELECT * FROM users WHERE email = ?', [$email]);
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        // PHP true/false would be sent as "1"/"" — MySQL strict mode rejects "".
        $params = array_map(static fn ($v) => is_bool($v) ? (int) $v : $v, $params);
        $stmt->execute($params);
        return $stmt;
    }

    /** First row or null. */
    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** All rows. */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** Single value of the first column of the first row (e.g. COUNT(*)). */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** Runs an INSERT and returns the new auto-increment id. */
    public function insert(string $sql, array $params = []): int
    {
        $this->run($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /** Runs UPDATE/DELETE and returns the number of affected rows. */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * All-or-nothing: if anything inside $work throws, every change made
     * inside it is rolled back. Nested calls simply join the outer one.
     *
     *   $db->transaction(function (Database $db) { ...several queries... });
     */
    public function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $work($this);
        }
        $this->pdo->beginTransaction();
        try {
            $result = $work($this);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            $this->afterCommit = []; // nothing was saved, so nothing is announced
            throw $e;
        }
        $this->runAfterCommit();
        return $result;
    }

    /**
     * Run $job once the current transaction is saved (right away when there is
     * none). Used for emails and calendar updates, so they never go out for
     * changes that were rolled back and never hold a transaction open on a slow network.
     */
    public function afterCommit(callable $job): void
    {
        if ($this->pdo->inTransaction()) {
            $this->afterCommit[] = $job;
            return;
        }
        $job();
    }

    private function runAfterCommit(): void
    {
        while ($job = array_shift($this->afterCommit)) {
            $job();
        }
    }
}
