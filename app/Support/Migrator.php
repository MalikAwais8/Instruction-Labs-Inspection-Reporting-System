<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Schema migration runner.
 *
 * Migrations live in database/migrations and are plain PHP files returning an
 * anonymous subclass of {@see Migration}. They are applied in file-name order
 * and recorded in the "migrations" table so the process is idempotent.
 */
final class Migrator
{
    /**
     * @return array<string,string> migration name => absolute path
     */
    public static function files(): array
    {
        $directory = DATABASE_PATH . '/migrations';

        if (!is_dir($directory)) {
            return [];
        }

        $files = glob($directory . '/*.php') ?: [];
        sort($files, SORT_STRING);

        $result = [];

        foreach ($files as $file) {
            $result[basename($file, '.php')] = $file;
        }

        return $result;
    }

    /**
     * Create the bookkeeping table if it does not exist yet.
     */
    public static function ensureRepository(): void
    {
        Database::run(
            'CREATE TABLE IF NOT EXISTS migrations (
                id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                migration         VARCHAR(190) NOT NULL,
                batch             INT         NOT NULL,
                execution_time_ms INT         NOT NULL DEFAULT 0,
                applied_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_migrations_name (migration)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function applied(): array
    {
        self::ensureRepository();

        $rows = Database::fetchAll('SELECT * FROM migrations ORDER BY id');
        $applied = [];

        foreach ($rows as $row) {
            $applied[(string) $row['migration']] = $row;
        }

        return $applied;
    }

    /**
     * @return array<int,string>
     */
    public static function pending(): array
    {
        $applied = self::applied();
        $pending = [];

        foreach (array_keys(self::files()) as $name) {
            if (!isset($applied[$name])) {
                $pending[] = $name;
            }
        }

        return $pending;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function status(): array
    {
        $applied = self::applied();
        $status = [];

        foreach (self::files() as $name => $path) {
            $row = $applied[$name] ?? null;

            $status[] = [
                'migration'   => $name,
                'applied'     => $row !== null,
                'batch'       => $row !== null ? (int) $row['batch'] : null,
                'applied_at'  => $row !== null ? (string) $row['applied_at'] : null,
                'duration_ms' => $row !== null ? (int) $row['execution_time_ms'] : null,
            ];
        }

        return $status;
    }

    /**
     * Apply every pending migration.
     *
     * @param callable|null $log receives progress messages
     * @return array<int,string> names of the applied migrations
     */
    public static function migrate(?callable $log = null): array
    {
        self::ensureRepository();

        $pending = self::pending();

        if ($pending === []) {
            if ($log !== null) {
                $log('Nothing to migrate - the database is up to date.');
            }

            return [];
        }

        $batch = (int) (Database::fetchValue('SELECT MAX(batch) FROM migrations') ?? 0) + 1;
        $applied = [];

        foreach ($pending as $name) {
            $path = self::files()[$name] ?? null;

            if ($path === null) {
                continue;
            }

            $migration = require $path;

            if (!$migration instanceof Migration) {
                throw new \RuntimeException('Migration "' . $name . '" must return a Migration instance.');
            }

            $start = microtime(true);

            $migration->up();

            $duration = (int) round((microtime(true) - $start) * 1000);

            Database::execute(
                'INSERT INTO migrations (migration, batch, execution_time_ms, applied_at)
                 VALUES (:migration, :batch, :duration, NOW(6))
                 ON DUPLICATE KEY UPDATE batch = VALUES(batch), execution_time_ms = VALUES(execution_time_ms)',
                ['migration' => $name, 'batch' => $batch, 'duration' => $duration]
            );

            $applied[] = $name;

            if ($log !== null) {
                $log('Migrated: ' . $name . ' (' . $duration . ' ms)');
            }
        }

        return $applied;
    }

    /**
     * Roll back the most recent batch (or a number of migrations).
     *
     * @param callable|null $log
     * @return array<int,string> names of the rolled back migrations
     */
    public static function rollback(int $steps = 1, ?callable $log = null): array
    {
        self::ensureRepository();

        $rows = Database::fetchAll('SELECT * FROM migrations ORDER BY id DESC LIMIT :limit', ['limit' => max(1, $steps)]);

        if ($rows === []) {
            if ($log !== null) {
                $log('Nothing to roll back.');
            }

            return [];
        }

        $rolledBack = [];

        foreach ($rows as $row) {
            $name = (string) $row['migration'];
            $path = self::files()[$name] ?? null;

            if ($path === null) {
                continue;
            }

            $migration = require $path;

            if (!$migration instanceof Migration) {
                throw new \RuntimeException('Migration "' . $name . '" must return a Migration instance.');
            }

            $migration->down();

            Database::execute('DELETE FROM migrations WHERE migration = :migration', ['migration' => $name]);

            $rolledBack[] = $name;

            if ($log !== null) {
                $log('Rolled back: ' . $name);
            }
        }

        return $rolledBack;
    }
}
