<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Base class for database migrations.
 *
 * A migration is a small class in database/migrations that returns an
 * anonymous subclass. Its up() method applies the schema change, down()
 * reverses it where a reversible change exists.
 */
abstract class Migration
{
    /**
     * Apply the migration.
     */
    abstract public function up(): void;

    /**
     * Reverse the migration (used by "migrate:rollback").
     */
    public function down(): void
    {
        // Most schema changes are intentionally irreversible.
    }

    /**
     * Execute a raw statement.
     */
    protected function statement(string $sql): void
    {
        Database::run($sql);
    }

    /**
     * Execute several statements in order.
     *
     * @param array<int,string> $statements
     */
    protected function statements(array $statements): void
    {
        foreach ($statements as $sql) {
            $this->statement($sql);
        }
    }

    /**
     * Drop a table if it exists.
     */
    protected function dropTable(string $table): void
    {
        $this->statement('DROP TABLE IF EXISTS `' . $table . '`');
    }
}
