<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

/**
 * General account visibility for operational pickers and filters.
 *
 * This is deliberately separate from ReportRecipientService: share recipients
 * follow their own role matrix and never include a System Administrator.
 *
 * The highest role owned by the actor decides the rule:
 *   - System Administrator: everyone except themselves;
 *   - Vice Chancellor: everyone except System Administrator and themselves;
 *   - Director IT: everyone except System Administrator, Vice Chancellor and themselves;
 *   - Manager IT: everyone except System Administrator, leadership roles and themselves;
 *   - IT Executive: themselves only.
 *
 * Vice Chancellor and Director IT are separate built-in roles, so visibility is
 * decided by role code rather than by a designation string.
 */
final class UserVisibilityService
{
    public const EXECUTIVE_ROLE = 'it_executive';

    public const MANAGER_ROLE = 'manager_it';

    public const DIRECTOR_ROLE = 'director_it';

    public const VC_ROLE = 'vice_chancellor';

    public const ADMINISTRATOR_ROLE = 'system_administrator';

    private const ROLE_LEVELS = [
        self::EXECUTIVE_ROLE     => 10,
        self::MANAGER_ROLE       => 20,
        self::DIRECTOR_ROLE      => 30,
        self::VC_ROLE            => 35,
        self::ADMINISTRATOR_ROLE => 40,
    ];

    /** @var array<int,array<string,mixed>|null> */
    private array $classificationCache = [];

    /** @var array<int,array<int,string>> */
    private array $roleCodeCache = [];

    /** @var array<string,array<int,int>> */
    private array $allowedIdsCache = [];

    /**
     * Accounts the actor may see.
     *
     * @return array<int,array<string,mixed>>
     */
    public function visible(int $actorId, bool $activeOnly = true, string $search = ''): array
    {
        $actor = $this->classify($actorId);
        if ($actor === null || ($actor['role'] ?? null) === null) {
            return [];
        }

        $sql = "SELECT u.id, u.full_name, u.email, u.employee_code, u.designation, u.status,
                       u.is_system_owner,
                       GROUP_CONCAT(DISTINCT r.code ORDER BY r.code SEPARATOR ',') AS role_codes
                  FROM users u
                  LEFT JOIN user_roles ur ON ur.user_id = u.id
                  LEFT JOIN roles r ON r.id = ur.role_id
                 WHERE u.deleted_at IS NULL";
        $params = [];

        if ($activeOnly) {
            $sql .= " AND u.status = 'active'";
        }

        $search = trim($search);
        if ($search !== '') {
            $sql .= ' AND (u.full_name LIKE :search OR u.email LIKE :search OR u.employee_code LIKE :search)';
            $params['search'] = '%' . $search . '%';
        }

        $sql .= ' GROUP BY u.id, u.full_name, u.email, u.employee_code, u.designation, u.status, u.is_system_owner
                  ORDER BY u.full_name ASC';

        try {
            $rows = Database::fetchAll($sql, $params);
        } catch (\Throwable $e) {
            return [];
        }

        $visible = [];
        foreach ($rows as $row) {
            $target = $this->classifyRow($row);
            if (!$this->canSeeClassification($actor, $target)) {
                continue;
            }

            $visible[] = [
                'id'              => (int) $row['id'],
                'full_name'       => (string) $row['full_name'],
                'email'           => (string) ($row['email'] ?? ''),
                'employee_code'   => (string) ($row['employee_code'] ?? ''),
                'designation'     => (string) ($row['designation'] ?? ''),
                'status'          => (string) ($row['status'] ?? ''),
                'is_system_owner' => (int) ($row['is_system_owner'] ?? 0),
                'role_codes'      => $target['role_codes'],
                'highest_role'    => $target['role'],
                'is_vc'           => (bool) ($target['is_vc'] ?? false),
            ];
        }

        return $visible;
    }

    /**
     * Ids of accounts the actor may see.
     *
     * @return array<int,int>
     */
    public function allowedIds(int $actorId, bool $activeOnly = true): array
    {
        $cacheKey = ($activeOnly ? 'active' : 'all') . ':' . $actorId;
        if (array_key_exists($cacheKey, $this->allowedIdsCache)) {
            return $this->allowedIdsCache[$cacheKey];
        }

        return $this->allowedIdsCache[$cacheKey] = array_values(array_map(
            'intval',
            array_column($this->visible($actorId, $activeOnly), 'id')
        ));
    }

    public function canSee(int $actorId, int $targetId): bool
    {
        $actor = $this->classify($actorId);
        $target = $this->classify($targetId);

        if ($actor === null || $target === null) {
            return false;
        }

        return $this->canSeeClassification($actor, $target);
    }

    /**
     * Return a submitted id only when it is visible to the actor.
     *
     * Used to neutralise crafted filter values before they reach a query.
     */
    public function clampId(int $actorId, int $candidateId, bool $activeOnly = true): int
    {
        if ($candidateId <= 0) {
            return 0;
        }

        return in_array($candidateId, $this->allowedIds($actorId, $activeOnly), true) ? $candidateId : 0;
    }

    /**
     * Build a safe IN predicate for the visible ids.
     *
     * @param array<int,int> $ids
     * @param array<string,mixed> $params
     */
    public function idPredicate(array $ids, string $column, string $prefix, array &$params): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return '1 = 0';
        }

        $placeholders = [];
        foreach ($ids as $index => $id) {
            $key = $prefix . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        return $column . ' IN (' . implode(',', $placeholders) . ')';
    }

    /**
     * @return array<string,mixed>|null
     */
    public function classification(int $actorId): ?array
    {
        return $this->classify($actorId);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function classify(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        if (array_key_exists($userId, $this->classificationCache)) {
            return $this->classificationCache[$userId];
        }

        try {
            $row = Database::fetchOne(
                'SELECT id, full_name, designation, status, is_system_owner
                   FROM users WHERE id = :id AND deleted_at IS NULL',
                ['id' => $userId]
            );
        } catch (\Throwable $e) {
            return $this->classificationCache[$userId] = null;
        }

        if ($row === null) {
            return $this->classificationCache[$userId] = null;
        }

        return $this->classificationCache[$userId] = $this->classifyRow($row, $userId);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function classifyRow(array $row, ?int $knownId = null): array
    {
        $id = $knownId ?? (int) ($row['id'] ?? 0);
        $codes = $this->roleCodes($id);
        $role = null;
        $level = -1;

        foreach ($codes as $code) {
            $codeLevel = self::ROLE_LEVELS[$code] ?? -1;
            if ($codeLevel > $level) {
                $level = $codeLevel;
                $role = $code;
            }
        }

        $isOwner = (int) ($row['is_system_owner'] ?? 0) === 1;
        if ($isOwner && $level < self::ROLE_LEVELS[self::ADMINISTRATOR_ROLE]) {
            $role = self::ADMINISTRATOR_ROLE;
            $level = self::ROLE_LEVELS[self::ADMINISTRATOR_ROLE];
        }

        return [
            'id'              => $id,
            'role'            => $role,
            'level'           => $level,
            'role_codes'      => $codes,
            'is_vc'           => $role === self::VC_ROLE,
            'is_system_owner' => $isOwner,
            'status'          => (string) ($row['status'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $actor
     * @param array<string,mixed> $target
     */
    private function canSeeClassification(array $actor, array $target): bool
    {
        $actorRole = (string) ($actor['role'] ?? '');
        if ($actorRole === '') {
            return false;
        }

        $targetId = (int) ($target['id'] ?? 0);
        $actorId = (int) ($actor['id'] ?? 0);
        $isSelf = $targetId === $actorId;

        // IT Executives are personal-scope accounts for every general list.
        if ($actorRole === self::EXECUTIVE_ROLE) {
            return $isSelf;
        }

        $targetIsAdmin = (string) ($target['role'] ?? '') === self::ADMINISTRATOR_ROLE
            || (bool) ($target['is_system_owner'] ?? false);

        if ($actorRole === self::ADMINISTRATOR_ROLE) {
            return !$isSelf;
        }
        if ($targetIsAdmin) {
            return false;
        }

        $targetRole = (string) ($target['role'] ?? '');
        $targetIsVc = $targetRole === self::VC_ROLE || (bool) ($target['is_vc'] ?? false);

        if ($actorRole === self::VC_ROLE) {
            return !$isSelf;
        }
        if ($actorRole === self::DIRECTOR_ROLE) {
            return !$isSelf && !$targetIsVc;
        }
        if ($actorRole === self::MANAGER_ROLE) {
            return !$isSelf && $targetRole !== self::DIRECTOR_ROLE && !$targetIsVc;
        }

        return false;
    }

    /** @return array<int,string> */
    private function roleCodes(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        if (array_key_exists($userId, $this->roleCodeCache)) {
            return $this->roleCodeCache[$userId];
        }

        try {
            $rows = Database::fetchAll(
                'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :id',
                ['id' => $userId]
            );
        } catch (\Throwable $e) {
            return $this->roleCodeCache[$userId] = [];
        }

        return $this->roleCodeCache[$userId] = array_values(array_map('strval', array_column($rows, 'code')));
    }
}
