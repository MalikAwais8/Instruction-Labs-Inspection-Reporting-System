<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

/**
 * Dashboard analytics are only ever drawn from data that belongs to the
 * signed-in user's remit:
 *
 * - IT Executive: their own work only.
 * - Manager IT: the IT department (IT Executive accounts) plus their own work.
 * - System Administrator: the whole system.
 * - Director IT and Vice Chancellor: data covered by reports shared with them,
 *   or by reports they shared themselves.
 */
final class DashboardScopeService
{
    public const PERSONAL = 'personal';

    public const DEPARTMENT = 'department';

    public const SYSTEM = 'system';

    public const RELATED = 'related';

    private const ROLE_LEVELS = [
        'it_executive'         => 10,
        'manager_it'           => 20,
        'director_it'          => 30,
        'vice_chancellor'      => 35,
        'system_administrator' => 40,
    ];

    /** @var array<int,string> */
    private array $scopeCache = [];

    public function scopeCode(int $userId): string
    {
        if ($userId <= 0) {
            return self::PERSONAL;
        }

        if (array_key_exists($userId, $this->scopeCache)) {
            return $this->scopeCache[$userId];
        }

        $highestRole = null;
        $highestLevel = -1;

        foreach ($this->roleCodes($userId) as $code) {
            $level = self::ROLE_LEVELS[$code] ?? -1;
            if ($level > $highestLevel) {
                $highestLevel = $level;
                $highestRole = $code;
            }
        }

        $scope = match ($highestRole) {
            'manager_it'           => self::DEPARTMENT,
            'director_it'          => self::RELATED,
            'vice_chancellor'      => self::RELATED,
            'system_administrator' => self::SYSTEM,
            default                => self::PERSONAL,
        };

        return $this->scopeCache[$userId] = $scope;
    }

    /**
     * SQL predicate for one chart subject. Placeholders are always named with
     * a ds_ prefix so they cannot collide with other query parameters.
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    public function predicate(int $userId, string $subject, string $alias): array
    {
        $scope = $this->scopeCode($userId);

        if ($scope === self::SYSTEM) {
            return ['1=1', []];
        }

        $params = ['ds_uid' => $userId];
        $userColumn = $this->userColumn($subject, $alias);

        if ($scope === self::DEPARTMENT) {
            $executive = "EXISTS (
                SELECT 1 FROM user_roles ur
                JOIN roles rr ON rr.id = ur.role_id
                WHERE ur.user_id = " . $userColumn . " AND rr.code = 'it_executive'
            )";

            return ['(' . $executive . ' OR ' . $userColumn . ' = :ds_uid)', $params];
        }

        if ($scope === self::RELATED) {
            return $this->relatedPredicate($userId, $subject, $alias);
        }

        if ($subject === 'inspections') {
            return [
                '(' . $alias . '.inspector_id = :ds_uid OR ' . $alias . '.assigned_exec_id = :ds_uid)',
                $params,
            ];
        }

        return [$userColumn . ' = :ds_uid', $params];
    }

    /**
     * @return array{0:string,1:array<string,mixed>}
     */
    private function relatedPredicate(int $userId, string $subject, string $alias): array
    {
        try {
            $shares = Database::fetchAll(
                "SELECT s.filters
                 FROM report_shares s
                 LEFT JOIN report_share_recipients sr ON sr.report_share_id = s.id
                 WHERE s.deleted_at IS NULL
                   AND s.revoked_at IS NULL
                   AND (s.expires_at IS NULL OR s.expires_at > UTC_TIMESTAMP())
                   AND (sr.user_id = :ds_uid OR s.created_by = :ds_uid)
                 GROUP BY s.id, s.filters",
                ['ds_uid' => $userId]
            );
        } catch (\Throwable $e) {
            return ['1=0', []];
        }

        $dateColumn = match ($subject) {
            'requirements' => $alias . '.due_at',
            'inspections'  => $alias . '.submitted_at',
            default        => $alias . '.reported_at',
        };

        $groups = [];
        $params = [];

        foreach ($shares as $index => $share) {
            $filters = $share['filters'] ?? null;
            if (is_string($filters)) {
                $filters = json_decode($filters, true);
            }
            if (!is_array($filters)) {
                continue;
            }

            $parts = [];

            $blockId = trim((string) ($filters['block_id'] ?? ''));
            if ($blockId !== '') {
                $key = 'ds_block_' . $index;
                $parts[] = $alias . '.block_id = :' . $key;
                $params[$key] = (int) $blockId;
            }

            $labId = trim((string) ($filters['lab_id'] ?? ''));
            if ($labId !== '') {
                $key = 'ds_lab_' . $index;
                $parts[] = $alias . '.lab_id = :' . $key;
                $params[$key] = (int) $labId;
            }

            $execId = trim((string) ($filters['exec_id'] ?? ''));
            if ($execId !== '') {
                $key = 'ds_exec_' . $index;
                $execValue = (int) $execId;

                if ($subject === 'inspections') {
                    $parts[] = '(' . $alias . '.inspector_id = :' . $key
                        . ' OR ' . $alias . '.assigned_exec_id = :' . $key . ')';
                } elseif ($subject === 'requirements') {
                    $parts[] = $alias . '.assigned_exec_id = :' . $key;
                } else {
                    $parts[] = $alias . '.reported_by = :' . $key;
                }

                $params[$key] = $execValue;
            }

            $from = trim((string) ($filters['from'] ?? ''));
            if ($from !== '') {
                $key = 'ds_from_' . $index;
                $parts[] = 'DATE(' . $dateColumn . ') >= :' . $key;
                $params[$key] = $from;
            }

            $to = trim((string) ($filters['to'] ?? ''));
            if ($to !== '') {
                $key = 'ds_to_' . $index;
                $parts[] = 'DATE(' . $dateColumn . ') <= :' . $key;
                $params[$key] = $to;
            }

            if ($parts !== []) {
                $groups[] = '(' . implode(' AND ', $parts) . ')';
            }
        }

        if ($groups === []) {
            return ['1=0', []];
        }

        return ['(' . implode(' OR ', $groups) . ')', $params];
    }

    private function userColumn(string $subject, string $alias): string
    {
        return match ($subject) {
            'inspections'  => $alias . '.inspector_id',
            'damage'       => $alias . '.reported_by',
            default        => $alias . '.assigned_exec_id',
        };
    }

    /** @return array<int,string> */
    private function roleCodes(int $userId): array
    {
        try {
            $rows = Database::fetchAll(
                'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :id',
                ['id' => $userId]
            );
        } catch (\Throwable $e) {
            return [];
        }

        return array_values(array_map('strval', array_column($rows, 'code')));
    }
}
