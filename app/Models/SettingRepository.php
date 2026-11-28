<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Key/value system settings.
 */
final class SettingRepository
{
    /**
     * @return array<string,string>
     */
    public function all(): array
    {
        $rows = Database::fetchAll('SELECT setting_key, setting_value FROM system_settings');
        $values = [];

        foreach ($rows as $row) {
            $values[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }

        return $values;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function grouped(): array
    {
        return Database::fetchAll(
            'SELECT setting_key, setting_value, value_type, category, label, description, is_sensitive, updated_at
             FROM system_settings ORDER BY category ASC, setting_key ASC'
        );
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = Database::fetchValue(
            'SELECT setting_value FROM system_settings WHERE setting_key = :key',
            ['key' => $key]
        );

        return $value === null ? $default : (string) $value;
    }

    /**
     * @param mixed $value
     */
    public function set(string $key, $value, string $type = 'string', ?int $actorId = null): void
    {
        if ($type === 'bool') {
            $stored = $value ? '1' : '0';
        } elseif ($type === 'json') {
            $stored = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $stored = (string) $value;
        }

        Database::execute(
            'INSERT INTO system_settings (setting_key, setting_value, value_type, updated_by, created_at, updated_at)
             VALUES (:key, :value, :type, :actor_id, NOW(6), NOW(6))
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), value_type = VALUES(value_type),
                updated_by = VALUES(updated_by), updated_at = NOW(6)',
            ['key' => $key, 'value' => $stored, 'type' => $type, 'actor_id' => $actorId]
        );
    }

    /**
     * @param array<string,mixed> $values
     */
    public function upsertMany(array $values, ?int $actorId = null): void
    {
        foreach ($values as $key => $value) {
            $type = 'string';

            if (is_bool($value)) {
                $type = 'bool';
            } elseif (is_int($value)) {
                $type = 'int';
            } elseif (is_array($value)) {
                $type = 'json';
            }

            $this->set((string) $key, $value, $type, $actorId);
        }
    }

    public function exists(string $key): bool
    {
        $value = Database::fetchValue(
            'SELECT setting_key FROM system_settings WHERE setting_key = :key',
            ['key' => $key]
        );

        return $value !== null;
    }
}
