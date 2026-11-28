<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

/**
 * Catalogue and runtime visibility for dashboard graphs.
 *
 * Each graph has one managed setting (`dashboard.chart.<key>.visibility`). The
 * setting stores an enabled flag and either the default role audience or an
 * explicit user allowlist chosen by a System Administrator.
 */
final class DashboardChartService
{
    public const SETTING_PREFIX = 'dashboard.chart.';

    private const SETTING_SUFFIX = '.visibility';

    private const DEFAULT_VISIBILITY = [
        'enabled'  => true,
        'mode'     => 'all',
        'user_ids' => [],
    ];

    /** @var array<string,array{label:string,description:string,roles:array<int,string>}> */
    private const DEFINITIONS = [
        'requirements_by_status' => [
            'label'       => 'Requirements by status',
            'description' => 'Standard dashboard: open, overdue and missed requirements.',
            'roles'       => ['it_executive', 'manager_it', 'system_administrator'],
        ],
        'requirements_by_block' => [
            'label'       => 'Requirements by block',
            'description' => 'Standard dashboard: requirement counts grouped by block.',
            'roles'       => ['manager_it', 'system_administrator'],
        ],
        'submitted_results' => [
            'label'       => 'Submitted results',
            'description' => 'Standard dashboard: pass and fail results from the last 30 days.',
            'roles'       => ['it_executive', 'manager_it', 'system_administrator'],
        ],
        'open_damage' => [
            'label'       => 'Open damage by severity',
            'description' => 'Standard dashboard: unresolved damage grouped by severity.',
            'roles'       => ['it_executive', 'manager_it', 'system_administrator'],
        ],
        'submission_trend' => [
            'label'       => 'Submission trend',
            'description' => 'Standard dashboard: submissions over the last six months.',
            'roles'       => ['it_executive', 'manager_it', 'system_administrator'],
        ],
        'requirements_by_lab' => [
            'label'       => 'Lab workload',
            'description' => 'Ranked table of exact counts and a 100% workload mix bar (on-track, overdue, missed) for every active lab.',
            'roles'       => ['manager_it', 'system_administrator', 'director_it', 'vice_chancellor'],
        ],
        'current_week_overview' => [
            'label'       => 'Current week · combined overview',
            'description' => 'One chart of this week’s open/overdue/missed requirements and pass/fail submissions.',
            'roles'       => ['it_executive', 'manager_it', 'system_administrator', 'director_it', 'vice_chancellor'],
        ],
        'leadership_requirements_by_block' => [
            'label'       => 'Leadership · requirements by block',
            'description' => 'Leadership overview: requirement counts grouped by block.',
            'roles'       => ['director_it', 'vice_chancellor'],
        ],
        'leadership_results_by_block' => [
            'label'       => 'Leadership · results by block',
            'description' => 'Leadership overview: pass and fail results by block.',
            'roles'       => ['director_it', 'vice_chancellor'],
        ],
    ];

    /**
     * @return array<string,array{label:string,description:string,roles:array<int,string>}>
     */
    public static function definitions(): array
    {
        return self::DEFINITIONS;
    }

    /**
     * @return array{enabled:bool,mode:string,user_ids:array<int,int>}
     */
    public static function defaultVisibility(): array
    {
        return self::DEFAULT_VISIBILITY;
    }

    public static function settingKey(string $chartKey): string
    {
        return self::SETTING_PREFIX . $chartKey . self::SETTING_SUFFIX;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{enabled:bool,mode:string,user_ids:array<int,int>}
     */
    public static function normalizeVisibility(array $input): array
    {
        $mode = (string) ($input['mode'] ?? 'all');
        $userIds = [];

        foreach ((array) ($input['user_ids'] ?? []) as $userId) {
            $id = (int) $userId;
            if ($id > 0) {
                $userIds[$id] = $id;
            }
        }

        return [
            'enabled'  => !empty($input['enabled']),
            'mode'     => $mode === 'selected' ? 'selected' : 'all',
            'user_ids' => array_values($userIds),
        ];
    }

    /**
     * @return array{enabled:bool,mode:string,user_ids:array<int,int>}
     */
    public function visibility(string $chartKey): array
    {
        if (!isset(self::DEFINITIONS[$chartKey])) {
            return self::DEFAULT_VISIBILITY;
        }

        $raw = SettingService::get(self::settingKey($chartKey), null);
        if ($raw === null || $raw === '') {
            return self::DEFAULT_VISIBILITY;
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);

        return self::normalizeVisibility(is_array($decoded) ? $decoded : self::DEFAULT_VISIBILITY);
    }

    public function isVisible(string $chartKey, int $userId): bool
    {
        if (!isset(self::DEFINITIONS[$chartKey]) || $userId <= 0) {
            return false;
        }

        $visibility = $this->visibility($chartKey);
        if (!$visibility['enabled']) {
            return false;
        }

        $classification = (new UserVisibilityService())->classification($userId);
        if (!is_array($classification)) {
            return false;
        }

        if ($visibility['mode'] === 'selected') {
            return in_array($userId, $visibility['user_ids'], true);
        }

        // Accounts without an explicit role use the same personal dashboard
        // scope as an IT Executive, so they keep the standard personal graphs.
        $role = (string) ($classification['role'] ?? '');
        if ($role === '') {
            $role = 'it_executive';
        }

        return in_array($role, self::DEFINITIONS[$chartKey]['roles'], true);
    }

    /**
     * Active accounts for the administrator's per-graph user picker.
     *
     * @return array<int,array{id:int,full_name:string,email:string,role_names:string}>
     */
    public function users(): array
    {
        try {
            $rows = Database::fetchAll(
                "SELECT u.id, u.full_name, u.email,
                        GROUP_CONCAT(DISTINCT r.name ORDER BY r.name SEPARATOR ', ') AS role_names
                   FROM users u
                   LEFT JOIN user_roles ur ON ur.user_id = u.id
                   LEFT JOIN roles r ON r.id = ur.role_id
                  WHERE u.status = 'active' AND u.deleted_at IS NULL
                  GROUP BY u.id, u.full_name, u.email
                  ORDER BY u.full_name ASC"
            );
        } catch (\Throwable $e) {
            return [];
        }

        return array_map(
            static fn (array $row): array => [
                'id'         => (int) ($row['id'] ?? 0),
                'full_name'  => (string) ($row['full_name'] ?? ''),
                'email'      => (string) ($row['email'] ?? ''),
                'role_names' => (string) ($row['role_names'] ?? ''),
            ],
            $rows
        );
    }
}
