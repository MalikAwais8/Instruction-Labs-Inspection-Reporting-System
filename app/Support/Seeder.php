<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Base class for seeders.
 *
 * A seeder is a plain PHP file in database/seeders returning an anonymous
 * subclass of this class. Seeders must be safe to run repeatedly: they
 * upsert rather than insert blindly.
 */
abstract class Seeder
{
    /**
     * Apply the seed data.
     */
    abstract public function run(): void;

    /**
     * Execute a raw statement.
     */
    protected function statement(string $sql): void
    {
        Database::run($sql);
    }

    /**
     * @param array<int,string> $statements
     */
    protected function statements(array $statements): void
    {
        foreach ($statements as $sql) {
            $this->statement($sql);
        }
    }
}
