<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\HttpException;

/**
 * Base model: generic, prepared-statement CRUD for one table.
 * Child classes only declare their table, writable columns and filters.
 *
 * Security note: VALUES are always bound with "?" placeholders.
 * Table and column NAMES cannot be bound, so they come only from the
 * static arrays below (written by us), never from user input.
 */
abstract class Model
{
    /** Table name. */
    protected static string $table;

    /** Columns that create()/update() may write (whitelist = no mass assignment). */
    protected static array $columns = [];

    /** ?query_param => SQL column (exact match filters for list()). */
    protected static array $filters = [];

    /** Columns searched by ?q= (LIKE). */
    protected static array $searchable = [];

    protected static string $orderBy = 't.id';

    /** SELECT used by find() and list(). Override to add JOINs. Table alias must be "t". */
    protected static function baseSelect(): string
    {
        return 'SELECT t.* FROM `' . static::$table . '` t';
    }

    protected static function db(): Database
    {
        return Database::getInstance();
    }

    public static function find(int $id): ?array
    {
        return self::db()->fetch(static::baseSelect() . ' WHERE t.id = ?', [$id]);
    }

    /** find() or HTTP 404. */
    public static function findOrFail(int $id, string $label = 'Record'): array
    {
        return static::find($id) ?? throw HttpException::notFound($label);
    }

    /**
     * Filtered, paginated list.
     * Supports ?page=1&per_page=25&q=text plus the filters declared in $filters.
     * $extraWhere lets a controller add a scope (e.g. "only my sections").
     */
    public static function list(array $query, string $extraWhere = '', array $extraParams = []): array
    {
        [$where, $params] = static::buildWhere($query);
        if ($extraWhere !== '') {
            $where[] = "($extraWhere)";
            $params = array_merge($params, $extraParams);
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        $perPage = min(100, max(1, (int) ($query['per_page'] ?? 25)));
        $page = max(1, (int) ($query['page'] ?? 1));
        $offset = ($page - 1) * $perPage;

        $total = (int) self::db()->fetchValue(
            'SELECT COUNT(*) FROM (' . static::baseSelect() . $whereSql . ') AS counted',
            $params
        );
        // LIMIT/OFFSET are integers we computed ourselves, so inlining them is safe.
        $rows = self::db()->fetchAll(
            static::baseSelect() . $whereSql . ' ORDER BY ' . static::$orderBy . " LIMIT $perPage OFFSET $offset",
            $params
        );

        return [$rows, [
            'page'        => $page,
            'per_page'    => $perPage,
            'total'       => $total,
            'total_pages' => (int) ceil($total / $perPage),
        ]];
    }

    protected static function buildWhere(array $query): array
    {
        $where = [];
        $params = [];
        foreach (static::$filters as $param => $column) {
            if (isset($query[$param]) && $query[$param] !== '') {
                $where[] = "$column = ?";
                $params[] = $query[$param];
            }
        }
        if (!empty($query['q']) && static::$searchable !== []) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $query['q']) . '%';
            $where[] = '(' . implode(' OR ', array_map(static fn ($c) => "$c LIKE ?", static::$searchable)) . ')';
            $params = array_merge($params, array_fill(0, count(static::$searchable), $like));
        }
        return [$where, $params];
    }

    public static function create(array $data): int
    {
        $data = array_intersect_key($data, array_flip(static::$columns));
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            static::$table,
            implode(', ', array_map(static fn ($c) => "`$c`", $cols)),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        return self::db()->insert($sql, array_values($data));
    }

    public static function update(int $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(static::$columns));
        if ($data === []) {
            return;
        }
        $set = implode(', ', array_map(static fn ($c) => "`$c` = ?", array_keys($data)));
        self::db()->execute(
            sprintf('UPDATE `%s` SET %s WHERE id = ?', static::$table, $set),
            [...array_values($data), $id]
        );
    }

    /**
     * Hard delete. If other rows still reference this one, MySQL refuses
     * (foreign key RESTRICT) and the front controller answers 409 Conflict.
     */
    public static function delete(int $id): void
    {
        self::db()->execute(sprintf('DELETE FROM `%s` WHERE id = ?', static::$table), [$id]);
    }
}
