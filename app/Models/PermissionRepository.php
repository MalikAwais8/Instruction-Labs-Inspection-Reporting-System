<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Permission registry persistence (mirrors config/permissions.php).
 */
final class PermissionRepository
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        return Database::fetchAll(
            'SELECT id, code, name, perm_group, description, is_system_level, is_delegable, requires_owner, sort_order
             FROM permissions ORDER BY perm_group ASC, sort_order ASC, name ASC'
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return Database::fetchOne('SELECT * FROM permissions WHERE code = :code', ['code' => $code]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM permissions WHERE id = :id', ['id' => $id]);
    }

    /**
     * @return array<int,string>
     */
    public function codes(): array
    {
        $codes = [];

        foreach ($this->all() as $row) {
            $codes[] = (string) $row['code'];
        }

        return $codes;
    }

    /**
     * Synchronise the registry table with config/permissions.php.
     *
     * @param array<string,array<string,mixed>> $registry
     * @return int number of rows written
     */
    public function syncFromRegistry(array $registry): int
    {
        $written = 0;
        $sortOrder = 0;

        foreach ($registry as $code => $definition) {
            $sortOrder += 10;

            Database::execute(
                'INSERT INTO permissions (code, name, perm_group, description, is_system_level, is_delegable, requires_owner, sort_order, created_at, updated_at)
                 VALUES (:code, :name, :perm_group, :description, :is_system_level, :is_delegable, :requires_owner, :sort_order, NOW(6), NOW(6))
                 ON DUPLICATE KEY UPDATE name = VALUES(name), perm_group = VALUES(perm_group),
                    description = VALUES(description), is_system_level = VALUES(is_system_level),
                    is_delegable = VALUES(is_delegable), requires_owner = VALUES(requires_owner),
                    sort_order = VALUES(sort_order), updated_at = NOW(6)',
                [
                    'code'            => (string) $code,
                    'name'            => (string) ($definition['name'] ?? $code),
                    'perm_group'      => (string) ($definition['group'] ?? 'general'),
                    'description'     => $definition['description'] ?? null,
                    'is_system_level' => (int) (($definition['system'] ?? false) ? 1 : 0),
                    'is_delegable'    => (int) (($definition['delegable'] ?? true) ? 1 : 0),
                    'requires_owner'  => (int) (($definition['owner_only'] ?? false) ? 1 : 0),
                    'sort_order'      => $sortOrder,
                ]
            );

            $written++;
        }

        return $written;
    }

    /**
     * @param array<string,mixed> $definition
     */
    public function upsertUserPermission(int $userId, int $permissionId, string $effect, ?int $actorId, ?string $note = null): void
    {
        Database::execute(
            'INSERT INTO user_permissions (user_id, permission_id, effect, granted_by, granted_at, revoked_at, note)
             VALUES (:user_id, :permission_id, :effect, :granted_by, NOW(6), NULL, :note)
             ON DUPLICATE KEY UPDATE effect = VALUES(effect), granted_by = VALUES(granted_by),
                granted_at = VALUES(granted_at), revoked_at = NULL, note = VALUES(note)',
            [
                'user_id'       => $userId,
                'permission_id' => $permissionId,
                'effect'        => $effect,
                'granted_by'    => $actorId,
                'note'          => $note,
            ]
        );
    }

    public function revokeUserPermission(int $userId, int $permissionId): void
    {
        Database::execute(
            'DELETE FROM user_permissions WHERE user_id = :user_id AND permission_id = :permission_id',
            ['user_id' => $userId, 'permission_id' => $permissionId]
        );
    }
}
