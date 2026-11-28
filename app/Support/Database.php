<?php

declare(strict_types=1);

namespace App\Support;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Thin PDO wrapper. Every query is executed through a prepared statement.
 */
final class Database
{
    private static ?PDO $pdo = null;

    private static ?string $connection = null;

    public static function pdo(?string $connection = null): PDO
    {
        $connection = $connection ?? (string) Config::get('database.default', 'mysql');

        if (self::$pdo !== null && self::$connection === $connection) {
            return self::$pdo;
        }

        $config = Config::get('database.connections.' . $connection);

        if (!is_array($config)) {
            throw new \RuntimeException('Database connection ["' . $connection . '"] is not configured.');
        }

        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=%s',
            $config['driver'] ?? 'mysql',
            $config['host'] ?? '127.0.0.1',
            (int) ($config['port'] ?? 3306),
            $config['database'] ?? '',
            $config['charset'] ?? 'utf8mb4'
        );

        $options = $config['options'] ?? [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];

        try {
            $pdo = new PDO(
                $dsn,
                (string) ($config['username'] ?? ''),
                (string) ($config['password'] ?? ''),
                $options
            );
        } catch (PDOException $e) {
            // Never leak credentials or SQL internals to the user.
            throw new \RuntimeException('Database connection failed. Check the environment configuration.', 0, $e);
        }

        $pdo->exec("SET time_zone = '" . ($config['timezone'] ?? '+00:00') . "'");
        $pdo->exec("SET NAMES " . ($config['charset'] ?? 'utf8mb4') . " COLLATE " . ($config['collation'] ?? 'utf8mb4_unicode_ci'));
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

        self::$pdo = $pdo;
        self::$connection = $connection;

        return $pdo;
    }

    /**
     * @param array<string|int,mixed> $params
     */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        // Native prepares reject the same named placeholder used more than once
        // (e.g. the search boxes that test several columns with :search). Give
        // each occurrence its own name so every repository can reuse a value.
        [$sql, $params] = self::expandRepeatedParameters($sql, $params);

        $statement = self::pdo()->prepare($sql);

        foreach ($params as $key => $value) {
            $name = is_int($key) ? $key + 1 : ':' . ltrim((string) $key, ':');

            if (is_bool($value)) {
                $statement->bindValue($name, $value, PDO::PARAM_BOOL);
            } elseif ($value === null) {
                $statement->bindValue($name, null, PDO::PARAM_NULL);
            } elseif (is_int($value)) {
                $statement->bindValue($name, $value, PDO::PARAM_INT);
            } else {
                $statement->bindValue($name, (string) $value, PDO::PARAM_STR);
            }
        }

        $statement->execute();

        return $statement;
    }

    /**
     * Rewrite repeated named placeholders into unique ones.
     *
     * @param array<string|int,mixed> $params
     * @return array{0:string,1:array<string|int,mixed>}
     */
    private static function expandRepeatedParameters(string $sql, array $params): array
    {
        if (preg_match_all('/(?<!:):([a-zA-Z_][a-zA-Z0-9_]*)/', $sql, $matches, PREG_OFFSET_CAPTURE) < 2) {
            return [$sql, $params];
        }

        $counts = [];
        foreach ($matches[1] as $match) {
            $name = (string) $match[0];
            $counts[$name] = ($counts[$name] ?? 0) + 1;
        }

        $rewritten = '';
        $cursor = 0;
        $seen = [];
        $bound = [];

        foreach ($matches[0] as $index => $token) {
            $name = (string) $matches[1][$index][0];
            $offset = (int) $token[1];
            $placeholder = (string) $token[0];

            $rewritten .= substr($sql, $cursor, $offset - $cursor);

            if (($counts[$name] ?? 0) > 1) {
                $occurrence = $seen[$name] ?? 0;
                $seen[$name] = $occurrence + 1;
                $unique = $name . '__' . $occurrence;
                $rewritten .= ':' . $unique;

                if (array_key_exists($name, $params)) {
                    $bound[$unique] = $params[$name];
                }
            } else {
                $rewritten .= $placeholder;
            }

            $cursor = $offset + strlen($placeholder);
        }

        $rewritten .= substr($sql, $cursor);

        foreach ($counts as $name => $count) {
            if ($count > 1) {
                unset($params[$name]);
            }
        }

        return [$rewritten, array_merge($params, $bound)];
    }

    /**
     * @param array<string|int,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /**
     * @param array<string|int,mixed> $params
     * @return array<string,mixed>|null
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string|int,mixed> $params
     * @return mixed
     */
    public static function fetchValue(string $sql, array $params = [])
    {
        $value = self::run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<string|int,mixed> $params
     */
    public static function execute(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    /**
     * @param array<string|int,mixed> $params
     */
    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);

        return (int) self::pdo()->lastInsertId();
    }

    /**
     * Run a callback inside a transaction. Any exception rolls the work back.
     *
     * @template T
     * @param callable(PDO):T $callback
     * @return T
     */
    public static function transaction(callable $callback)
    {
        $pdo = self::pdo();

        if ($pdo->inTransaction()) {
            // Nested call: reuse the outer transaction.
            return $callback($pdo);
        }

        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    public static function isConnected(): bool
    {
        try {
            self::pdo();

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function disconnect(): void
    {
        self::$pdo = null;
        self::$connection = null;
    }

    /** Database server version (used by the health check). */
    public static function version(): ?string
    {
        try {
            $version = self::fetchValue('SELECT VERSION()');
        } catch (\Throwable $e) {
            return null;
        }

        return $version === null ? null : (string) $version;
    }
}
