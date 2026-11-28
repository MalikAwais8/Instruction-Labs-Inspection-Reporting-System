<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Race-safe reference counters (INS-2026-00001, DMG-2026-00001, ...).
 */
final class SequenceRepository
{
    /**
     * Allocate the next value for a sequence inside the current transaction.
     */
    public function next(string $name): int
    {
        Database::execute(
            'INSERT INTO sequences (name, value, updated_at) VALUES (:name, 0, NOW(6))
             ON DUPLICATE KEY UPDATE name = VALUES(name)',
            ['name' => $name]
        );

        Database::execute(
            'UPDATE sequences SET value = LAST_INSERT_ID(value + 1), updated_at = NOW(6) WHERE name = :name',
            ['name' => $name]
        );

        return (int) Database::fetchValue('SELECT LAST_INSERT_ID() AS value');
    }

    public function current(string $name): int
    {
        return (int) Database::fetchValue(
            'SELECT value FROM sequences WHERE name = :name',
            ['name' => $name]
        );
    }
}
