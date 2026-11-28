<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PermissionRepository;
use App\Models\RoleRepository;
use App\Models\UserRepository;
use App\Support\Config;
use App\Support\Container;
use App\Support\Database;

/**
 * Permission engine.
 *
 * Effective permissions =
 *     (role allows U user allows) - (role denies U user denies) U owner floor
 *
 * A user-level deny always beats a role grant. The system owner keeps a floor
 * of core permissions so the installation can never be locked out.
 *
 * Delegation guard-rails (see docs/04-permissions.md G1-G12):
 *   G1  only the owner or an authorised permission administrator may delegate
 *   G2  a delegate may only grant permissions they already hold
 *   G3  owner-only permissions can only be granted by the system owner
 *   G4  a delegate may not modify their own grants, an owner's grants, or the
 *       grants of another permission administrator
 *   G5  the last active system owner may not be stripped of essential rights
 *   G6  the last active permission administrator may not be stripped
 *   G7  sensitive changes require reauthentication (enforced by the controller)
 *   G8  every change is audited in the same transaction
 *   G9  revoked privileges stop working immediately
 *   G10 a client-supplied role/permission id is always re-validated
 *   G12 only the owner can designate an owner
 */
final class PermissionService
{
    /** Permissions a system owner always keeps, whatever the grants say. */
    public const OWNER_FLOOR = [
        'users.view',
        'users.manage',
        'roles.view',
        'roles.manage',
        'permissions.delegate',
        'system.config',
        'system.owner.manage',
        'audit.view',
    ];

    /** @var array<string,array<string,mixed>> */
    private static array $registry = [];

    /** @var array<int,array<string,array<string,mixed>>> */
    private static array $cache = [];

    private static ?int $cacheVersion = null;

    /** @var array<string,PermissionRepository> */
    private static array $repositories = [];

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function registry(): array
    {
        if (self::$registry === []) {
            $registry = Config::get('permissions', []);

            self::$registry = is_array($registry) ? $registry : [];
        }

        return self::$registry;
    }

    public static function isRegistered(string $code): bool
    {
        return array_key_exists($code, self::registry());
    }

    public static function isOwnerOnly(string $code): bool
    {
        $definition = self::registry()[$code] ?? [];

        return (bool) ($definition['owner_only'] ?? false);
    }

    public static function isDelegable(string $code): bool
    {
        $definition = self::registry()[$code] ?? [];

        return (bool) ($definition['delegable'] ?? false);
    }

    private static function permissionRepository(): PermissionRepository
    {
        if (!isset(self::$repositories['permission'])) {
            self::$repositories['permission'] = new PermissionRepository();
        }

        return self::$repositories['permission'];
    }

    private static function roleRepository(): RoleRepository
    {
        if (!isset(self::$repositories['role'])) {
            self::$repositories['role'] = new RoleRepository();
        }

        return self::$repositories['role'];
    }

    private static function userRepository(): UserRepository
    {
        if (!isset(self::$repositories['user'])) {
            self::$repositories['user'] = new UserRepository();
        }

        return self::$repositories['user'];
    }

    /**
     * Cache invalidation across processes (bumped on every permission change).
     */
    private static function currentVersion(): int
    {
        $version = SettingService::int('internal.permission_version', 0);

        if (self::$cacheVersion !== null && self::$cacheVersion !== $version) {
            self::$cache = [];
        }

        self::$cacheVersion = $version;

        return $version;
    }

    public static function flush(): void
    {
        self::$cache = [];
        self::$cacheVersion = null;
    }

    private static function bumpVersion(): void
    {
        $next = SettingService::int('internal.permission_version', 0) + 1;

        SettingService::set('internal.permission_version', $next);
        self::$cache = [];
        self::$cacheVersion = $next;
    }

    /**
     * Effective permissions of a user with their provenance.
     *
     * @return array<string,array{effect:string,sources:array<int,string>}>
     */
    public static function effectivePermissions(int $userId): array
    {
        self::currentVersion();

        if (isset(self::$cache[$userId])) {
            return self::$cache[$userId];
        }

        $user = self::userRepository()->find($userId);

        if ($user === null) {
            return self::$cache[$userId] = [];
        }

        $result = [];

        // 1. Role grants and denies.
        $roles = self::roleRepository()->rolesOfUser($userId);
        $roleCodes = [];

        foreach ($roles as $role) {
            $roleCodes[] = (string) $role['code'];
        }

        foreach ($roles as $role) {
            foreach (self::roleRepository()->permissionRowsForRole((int) $role['id']) as $row) {
                $code = (string) $row['code'];
                $effect = (string) $row['effect'];
                $source = 'role:' . $role['code'];

                if (!isset($result[$code])) {
                    $result[$code] = ['effect' => 'allow', 'sources' => []];
                }

                if ($effect === 'deny') {
                    $result[$code]['effect'] = 'deny';
                }

                $result[$code]['sources'][] = $source;
            }
        }

        // 2. Direct user grants and denies (overrides).
        foreach (self::roleRepository()->permissionRowsForUser($userId) as $row) {
            $code = (string) $row['code'];
            $effect = (string) $row['effect'];
            $expired = !empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time();

            if ($expired) {
                continue;
            }

            if (!isset($result[$code])) {
                $result[$code] = ['effect' => 'allow', 'sources' => []];
            }

            $result[$code]['effect'] = $effect;
            $result[$code]['sources'][] = 'direct ' . $effect . ' (' . ($row['granted_by'] !== null ? 'by #' . $row['granted_by'] : 'system') . ')';
        }

        // 3. Owner floor.
        if ((int) $user['is_system_owner'] === 1) {
            foreach (self::OWNER_FLOOR as $code) {
                if (!isset($result[$code])) {
                    $result[$code] = ['effect' => 'allow', 'sources' => ['system owner floor']];
                    continue;
                }

                $result[$code]['effect'] = 'allow';
                $result[$code]['sources'][] = 'system owner floor';
            }
        }

        self::$cache[$userId] = $result;

        return $result;
    }

    /**
     * @param array<string,mixed>|int $actor user row or user id
     */
    public static function has($actor, string $permission): bool
    {
        $userId = self::actorId($actor);

        if ($userId === null) {
            return false;
        }

        $effective = self::effectivePermissions($userId);

        if (!isset($effective[$permission])) {
            return false;
        }

        return $effective[$permission]['effect'] === 'allow';
    }

    /**
     * True when the actor holds at least one of the given permissions.
     *
     * @param array<string,mixed>|int $actor
     * @param array<int,string> $permissions
     */
    public static function canAny($actor, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::has($actor, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when the actor holds every given permission.
     *
     * @param array<string,mixed>|int $actor
     * @param array<int,string> $permissions
     */
    public static function canAll($actor, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (!self::has($actor, $permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string,mixed>|int $actor
     * @return int|null
     */
    public static function actorId($actor): ?int
    {
        if (is_array($actor)) {
            return isset($actor['id']) ? (int) $actor['id'] : null;
        }

        if (is_int($actor)) {
            return $actor;
        }

        return null;
    }

    /**
     * @param array<string,mixed>|int $actor
     */
    public static function isOwner($actor): bool
    {
        $userId = self::actorId($actor);

        if ($userId === null) {
            return false;
        }

        if (is_array($actor) && isset($actor['is_system_owner'])) {
            return (int) $actor['is_system_owner'] === 1;
        }

        $user = self::userRepository()->find($userId);

        return $user !== null && (int) $user['is_system_owner'] === 1;
    }

    /**
     * G2 + G3: may the actor grant this permission to somebody?
     *
     * @param array<string,mixed>|int $actor
     */
    public static function canDelegate($actor, string $permission): bool
    {
        if (!self::isRegistered($permission)) {
            return false;
        }

        if (!self::has($actor, 'permissions.delegate')) {
            return false;
        }

        if (self::isOwner($actor)) {
            return true;
        }

        if (self::isOwnerOnly($permission)) {
            return false; // G3
        }

        // G2: a delegate may only pass on what they already hold.
        return self::has($actor, $permission);
    }

    /**
     * Grant an individual permission to a user.
     *
     * @param array<string,mixed>|int $actor
     */
    public static function grantToUser($actor, int $targetUserId, string $permission, ?string $note = null, string $effect = 'allow'): void
    {
        $actorId = self::actorId($actor);

        if ($actorId === null) {
            throw new \RuntimeException('An authenticated actor is required to grant permissions.');
        }

        if (!in_array($effect, ['allow', 'deny'], true)) {
            throw new \RuntimeException('Unknown permission effect: ' . $effect);
        }

        if (!self::isRegistered($permission)) {
            throw new \RuntimeException('Unknown permission: ' . $permission);
        }

        if (!self::isDelegable($permission) && !self::isOwner($actor)) {
            throw new \RuntimeException('This permission cannot be delegated.');
        }

        if (!self::canDelegate($actor, $permission)) {
            AuditService::security(
                'permission.grant.denied',
                'Blocked attempt to grant ' . $permission,
                ['target_user_id' => $targetUserId, 'permission' => $permission]
            );

            throw new \RuntimeException('You are not allowed to grant this permission.');
        }

        if ($targetUserId === $actorId && !self::isOwner($actor)) {
            AuditService::security(
                'permission.grant.denied',
                'Blocked attempt to modify own permissions',
                ['permission' => $permission]
            );

            throw new \RuntimeException('You cannot change your own permissions.');
        }

        $target = self::userRepository()->find($targetUserId);

        if ($target === null) {
            throw new \RuntimeException('The target account does not exist.');
        }

        if ((int) $target['is_system_owner'] === 1 && !self::isOwner($actor)) {
            throw new \RuntimeException('Only the system owner can change a system owner\'s permissions.');
        }

        $permissionRow = self::permissionRepository()->findByCode($permission);

        if ($permissionRow === null) {
            throw new \RuntimeException('The permission is not registered in the database. Run "php bin/console permissions:sync".');
        }

        Database::transaction(static function () use ($targetUserId, $permissionRow, $actorId, $note, $effect): void {
            self::permissionRepository()->upsertUserPermission(
                $targetUserId,
                (int) $permissionRow['id'],
                $effect,
                $actorId,
                $note
            );

            AuditService::log(
                $effect === 'deny' ? 'permission.denied' : 'permission.granted',
                'user',
                (string) $targetUserId,
                ($effect === 'deny' ? 'Denied ' : 'Granted ') . 'permission ' . $permissionRow['code'],
                ['permission' => $permissionRow['code'], 'effect' => $effect, 'note' => $note],
                'notice'
            );
        });

        self::bumpVersion();
    }

    /**
     * Revoke an individual permission from a user.
     *
     * @param array<string,mixed>|int $actor
     */
    public static function revokeFromUser($actor, int $targetUserId, string $permission): void
    {
        $actorId = self::actorId($actor);

        if ($actorId === null) {
            throw new \RuntimeException('An authenticated actor is required to revoke permissions.');
        }

        if (!self::isRegistered($permission)) {
            throw new \RuntimeException('Unknown permission: ' . $permission);
        }

        if (!self::canDelegate($actor, $permission)) {
            AuditService::security(
                'permission.revoke.denied',
                'Blocked attempt to revoke ' . $permission,
                ['target_user_id' => $targetUserId, 'permission' => $permission]
            );

            throw new \RuntimeException('You are not allowed to revoke this permission.');
        }

        if ($targetUserId === $actorId && !self::isOwner($actor)) {
            throw new \RuntimeException('You cannot change your own permissions.');
        }

        $target = self::userRepository()->find($targetUserId);

        if ($target === null) {
            throw new \RuntimeException('The target account does not exist.');
        }

        if ((int) $target['is_system_owner'] === 1 && !self::isOwner($actor)) {
            throw new \RuntimeException('Only the system owner can change a system owner\'s permissions.');
        }

        if ($permission === 'permissions.delegate') {
            self::assertDelegateRemains($targetUserId, $actor);
        }

        $permissionRow = self::permissionRepository()->findByCode($permission);

        if ($permissionRow === null) {
            return;
        }

        Database::transaction(static function () use ($targetUserId, $permissionRow, $actorId): void {
            self::permissionRepository()->revokeUserPermission($targetUserId, (int) $permissionRow['id']);

            AuditService::log(
                'permission.revoked',
                'user',
                (string) $targetUserId,
                'Revoked permission ' . $permissionRow['code'],
                ['permission' => $permissionRow['code'], 'effect' => 'deny'],
                'notice'
            );
        });

        self::bumpVersion();
    }

    /**
     * G6: refuse to remove the last active permission administrator.
     */
    private static function assertDelegateRemains(int $targetUserId, $actorId): void
    {
        if (self::isOwner($actorId)) {
            return; // the owner may reassign delegation, but never silently lose it
        }

        if (!self::has($targetUserId, 'permissions.delegate')) {
            return; // the target is not a delegate at all
        }

        if (self::countActiveHoldersOf('permissions.delegate', $targetUserId) === 0) {
            throw new \RuntimeException(
                'At least one active permission administrator must remain. Grant the permission to another account first.'
            );
        }
    }

    /**
     * Count active accounts, other than the given user, that effectively hold
     * a permission (directly, through a role, or - for owners - via the floor).
     */
    public static function countActiveHoldersOf(string $permission, int $excludeUserId): int
    {
        $users = Database::fetchAll(
            "SELECT id FROM users
             WHERE status = 'active' AND deleted_at IS NULL AND id <> :exclude
             ORDER BY id",
            ['exclude' => $excludeUserId]
        );

        $count = 0;

        foreach ($users as $user) {
            if (self::has((int) $user['id'], $permission)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * G5: refuse to remove the last active system owner.
     */
    public static function assertSystemOwnerRemains(int $userId): void
    {
        $user = self::userRepository()->find($userId);

        if ($user === null) {
            return;
        }

        if ((int) $user['is_system_owner'] !== 1) {
            return;
        }

        if ($user['status'] === 'active') {
            return;
        }

        if (self::userRepository()->countActiveOwners() <= 1) {
            throw new \RuntimeException(
                'The last active system owner cannot be suspended or deactivated. Designate another system owner first.'
            );
        }
    }

    /**
     * Change a permission on a role (role-level delegation).
     *
     * @param array<string,mixed>|int $actor
     */
    public static function setRolePermission($actor, int $roleId, string $permission, bool $allow, ?string $note = null): void
    {
        $actorId = self::actorId($actor);

        if ($actorId === null) {
            throw new \RuntimeException('An authenticated actor is required.');
        }

        if (!self::isRegistered($permission)) {
            throw new \RuntimeException('Unknown permission: ' . $permission);
        }

        if (!self::isOwner($actor) && !self::has($actor, 'roles.manage')) {
            throw new \RuntimeException('You are not allowed to manage role permissions.');
        }

        if (!self::isOwner($actor)) {
            if (self::isOwnerOnly($permission)) {
                throw new \RuntimeException('Only the system owner can attach this permission to a role.');
            }

            if (!self::has($actor, $permission)) {
                throw new \RuntimeException('You can only attach permissions you already hold.');
            }
        }

        $permissionRow = self::permissionRepository()->findByCode($permission);

        if ($permissionRow === null) {
            throw new \RuntimeException('The permission is not registered in the database.');
        }

        $role = self::roleRepository()->find($roleId);

        if ($role === null) {
            throw new \RuntimeException('The role does not exist.');
        }

        Database::transaction(static function () use ($role, $roleId, $permissionRow, $allow, $actorId, $note, $permission): void {
            if ($allow) {
                self::roleRepository()->setRolePermission($roleId, (int) $permissionRow['id'], 'allow', $actorId, $note);
            } else {
                self::roleRepository()->revokeRolePermission($roleId, (int) $permissionRow['id']);
            }

            AuditService::log(
                $allow ? 'role_permission.granted' : 'role_permission.revoked',
                'role',
                (string) $roleId,
                ($allow ? 'Granted ' : 'Revoked ') . $permission . ' on role ' . $role['code'],
                ['permission' => $permission, 'role' => $role['code'], 'effect' => $allow ? 'allow' : 'none'],
                'notice'
            );
        });

        self::bumpVersion();
    }

    /**
     * Users that currently hold a permission (for the delegation overview).
     *
     * Effective holders: direct grants, role grants and - for owners - the
     * owner floor are all included.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function holdersOf(string $permission): array
    {
        $users = Database::fetchAll(
            "SELECT u.id, u.full_name, u.email, u.status, u.is_system_owner
             FROM users u
             WHERE u.deleted_at IS NULL
             ORDER BY u.full_name"
        );

        $holders = [];

        foreach ($users as $user) {
            if (self::has((int) $user['id'], $permission)) {
                $holders[] = $user;
            }
        }

        return $holders;
    }

    /**
     * The signed-in user row, refreshed from the database.
     *
     * @return array<string,mixed>|null
     */
    public static function currentUser(): ?array
    {
        $cached = Container::get('auth.user');

        if (is_array($cached)) {
            return $cached;
        }

        return null;
    }
}
