<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RoleRepository;
use App\Support\HttpException;

/**
 * Rules for the user administration screens.
 *
 * A Manager IT account may only work with IT Executive accounts. Roles above
 * Manager IT (Director IT / VC and System Administrator) keep the full user
 * register, while account deletion and force deletion stay with System
 * Administrators only.
 */
final class UserManagementPolicy
{
    public const MANAGER_ROLE = 'manager_it';

    public const EXECUTIVE_ROLE = 'it_executive';

    public const ADMINISTRATOR_ROLE = 'system_administrator';

    /** Roles at or above this level are not limited by the Manager IT scope. */
    private const MANAGER_LEVEL = 20;

    /** Only System Administrator roles may delete accounts. */
    private const ADMINISTRATOR_LEVEL = 40;

    private RoleRepository $roles;

    public function __construct()
    {
        $this->roles = new RoleRepository();
    }

    /**
     * Whether this actor must be limited to IT Executive accounts.
     */
    public function isLimitedToExecutives(int $actorId): bool
    {
        $isManager = false;

        foreach ($this->roles->rolesOfUser($actorId) as $role) {
            if ((int) ($role['hierarchy_level'] ?? 0) > self::MANAGER_LEVEL) {
                return false;
            }

            if (($role['code'] ?? '') === self::MANAGER_ROLE) {
                $isManager = true;
            }
        }

        return $isManager;
    }

    /**
     * Stop a scoped actor from reaching accounts outside their remit.
     *
     * @throws HttpException
     */
    public function assertCanManage(int $actorId, int $targetId): void
    {
        if (!$this->isLimitedToExecutives($actorId)) {
            return;
        }

        if (!$this->hasRole($targetId, self::EXECUTIVE_ROLE)) {
            throw new HttpException(403, 'Manager IT accounts can only view and manage IT Executive accounts.');
        }
    }

    /**
     * Deleting and force-deleting accounts is a System Administrator action.
     */
    public function canDeleteUsers(int $actorId): bool
    {
        foreach ($this->roles->rolesOfUser($actorId) as $role) {
            if ((int) ($role['hierarchy_level'] ?? 0) >= self::ADMINISTRATOR_LEVEL) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws HttpException
     */
    public function assertCanDelete(int $actorId): void
    {
        if (!$this->canDeleteUsers($actorId)) {
            throw new HttpException(403, 'Only a System Administrator can delete or force-delete user accounts.');
        }
    }

    /**
     * Role ids a scoped actor may assign; null means every role is allowed.
     *
     * @return array<int,int>|null
     */
    public function allowedRoleIds(int $actorId): ?array
    {
        if (!$this->isLimitedToExecutives($actorId)) {
            return null;
        }

        $executive = $this->roles->findByCode(self::EXECUTIVE_ROLE);

        return $executive === null ? [] : [(int) $executive['id']];
    }

    public function hasRole(int $userId, string $code): bool
    {
        foreach ($this->roles->rolesOfUser($userId) as $role) {
            if (($role['code'] ?? '') === $code) {
                return true;
            }
        }

        return false;
    }
}
