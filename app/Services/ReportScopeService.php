<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

/**
 * Server-side data scope for generated reports.
 *
 * An IT Executive may be granted reports.generate by a System Administrator,
 * but their reports must only contain their own inspections, damage reports
 * and assignments. A crafted exec_id cannot widen that scope.
 *
 * The highest role decides the rule, matching ReportRecipientService: a user
 * who is both IT Executive and Manager IT is treated as Manager IT.
 */
final class ReportScopeService
{
    private const ROLE_LEVELS = [
        'it_executive'         => 10,
        'manager_it'           => 20,
        'director_it'          => 30,
        'vice_chancellor'      => 35,
        'system_administrator' => 40,
    ];

    /** @var array<int,bool> */
    private array $executiveOnlyCache = [];

    public function isExecutiveOnly(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        if (array_key_exists($userId, $this->executiveOnlyCache)) {
            return $this->executiveOnlyCache[$userId];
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

        return $this->executiveOnlyCache[$userId] = ($highestRole === 'it_executive');
    }

    /**
     * Force the executive filter to the signed-in user for self-scoped actors.
     * Other roles keep their requested filter.
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function apply(array $filters, int $userId): array
    {
        if ($this->isExecutiveOnly($userId)) {
            $filters['exec_id'] = (string) $userId;
        }

        return $filters;
    }

    /**
     * Extra predicate for damage reports, whose reporter column is reported_by.
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    public function damageScope(int $userId, string $alias = 'd'): array
    {
        if (!$this->isExecutiveOnly($userId)) {
            return ['1=1', []];
        }

        return [$alias . '.reported_by = :scope_exec', ['scope_exec' => $userId]];
    }

    /**
     * Extra predicate for assignment-driven reports.
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    public function assignmentScope(int $userId, string $alias = 'r'): array
    {
        if (!$this->isExecutiveOnly($userId)) {
            return ['1=1', []];
        }

        return [$alias . '.assigned_exec_id = :scope_exec', ['scope_exec' => $userId]];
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
