<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Role catalogue and role/user assignments.
 */
final class RoleRepository
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        return Database::fetchAll(
            'SELECT r.id, r.code, r.name, r.description, r.is_system, r.hierarchy_level,
                    (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS user_count,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id AND rp.effect = "allow") AS permission_count
             FROM roles r ORDER BY r.hierarchy_level DESC, r.name ASC'
        );
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(int $perPage = 25, int $offset = 0): array
    {
        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM roles');
        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            'SELECT r.id, r.code, r.name, r.description, r.is_system, r.hierarchy_level,
                    (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS user_count,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id AND rp.effect = "allow") AS permission_count
             FROM roles r ORDER BY r.hierarchy_level DESC, r.name ASC LIMIT ' . $perPage . ' OFFSET ' . $offset
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM roles WHERE id = :id', ['id' => $id]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return Database::fetchOne('SELECT * FROM roles WHERE code = :code', ['code' => $code]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO roles (code, name, description, is_system, hierarchy_level, is_assignable, created_by, created_at, updated_at)
             VALUES (:code, :name, :description, :is_system, :hierarchy_level, 1, :created_by, NOW(6), NOW(6))',
            [
                'code'            => (string) $data['code'],
                'name'            => (string) $data['name'],
                'description'     => $data['description'] ?? null,
                'is_system'       => (int) ($data['is_system'] ?? 0),
                'hierarchy_level' => (int) ($data['hierarchy_level'] ?? 10),
                'created_by'      => $data['created_by'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $data): void
    {
        Database::execute(
            'UPDATE roles SET name = :name, description = :description, hierarchy_level = :hierarchy_level, updated_at = NOW(6)
             WHERE id = :id',
            [
                'id'               => $id,
                'name'             => (string) $data['name'],
                'description'      => $data['description'] ?? null,
                'hierarchy_level'  => (int) ($data['hierarchy_level'] ?? 10),
            ]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function rolesOfUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT r.id, r.code, r.name, r.description, r.hierarchy_level, ur.assigned_at
             FROM user_roles ur JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id = :user_id ORDER BY r.hierarchy_level DESC',
            ['user_id' => $userId]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function permissionRowsForRole(int $roleId): array
    {
        return Database::fetchAll(
            'SELECT rp.id, rp.permission_id, rp.effect, rp.granted_at, rp.granted_by, rp.revoked_at, p.code, p.name, p.perm_group
             FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = :role_id AND rp.revoked_at IS NULL',
            ['role_id' => $roleId]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function permissionRowsForUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT up.id, up.permission_id, up.effect, up.granted_at, up.granted_by, up.revoked_at, up.expires_at, up.note,
                    p.code, p.name, p.perm_group
             FROM user_permissions up JOIN permissions p ON p.id = up.permission_id
             WHERE up.user_id = :user_id AND up.revoked_at IS NULL',
            ['user_id' => $userId]
        );
    }

    public function assignToUser(int $userId, int $roleId, ?int $actorId = null): void
    {
        Database::execute(
            'INSERT INTO user_roles (user_id, role_id, assigned_by, assigned_at, created_at)
             VALUES (:user_id, :role_id, :assigned_by, NOW(6), NOW(6))
             ON DUPLICATE KEY UPDATE assigned_by = VALUES(assigned_by), assigned_at = VALUES(assigned_at)',
            ['user_id' => $userId, 'role_id' => $roleId, 'assigned_by' => $actorId]
        );
    }

    public function removeFromUser(int $userId, int $roleId): void
    {
        Database::execute(
            'DELETE FROM user_roles WHERE user_id = :user_id AND role_id = :role_id',
            ['user_id' => $userId, 'role_id' => $roleId]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function usersWithRole(int $roleId): array
    {
        return Database::fetchAll(
            'SELECT u.id, u.full_name, u.email, u.status
             FROM user_roles ur JOIN users u ON u.id = ur.user_id
             WHERE ur.role_id = :role_id AND u.deleted_at IS NULL ORDER BY u.full_name',
            ['role_id' => $roleId]
        );
    }

    /**
     * @return array<int,int> role id => holder count
     */
    public function holderCounts(): array
    {
        $rows = Database::fetchAll(
            'SELECT role_id, COUNT(*) AS total FROM user_roles GROUP BY role_id'
        );

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['role_id']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function setRolePermission(int $roleId, int $permissionId, string $effect, ?int $actorId, ?string $note = null): void
    {
        Database::execute(
            'INSERT INTO role_permissions (role_id, permission_id, effect, granted_by, granted_at, revoked_at, note)
             VALUES (:role_id, :permission_id, :effect, :granted_by, NOW(6), NULL, :note)
             ON DUPLICATE KEY UPDATE effect = VALUES(effect), granted_by = VALUES(granted_by),
                granted_at = VALUES(granted_at), revoked_at = NULL, note = VALUES(note)',
            [
                'role_id'       => $roleId,
                'permission_id' => $permissionId,
                'effect'        => $effect,
                'granted_by'    => $actorId,
                'note'          => $note,
            ]
        );
    }

    public function revokeRolePermission(int $roleId, int $permissionId): void
    {
        Database::execute(
            'DELETE FROM role_permissions WHERE role_id = :role_id AND permission_id = :permission_id',
            ['role_id' => $roleId, 'permission_id' => $permissionId]
        );
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM roles WHERE id = :id', ['id' => $id]);
    }
}
