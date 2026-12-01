<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditRepository;
use App\Models\BlockRepository;
use App\Models\InspectionRepository;
use App\Models\ReportShareRepository;
use App\Models\RoleRepository;
use App\Models\UserRepository;
use App\Services\DashboardChartService;
use App\Services\DashboardScopeService;
use App\Services\PermissionService;
use App\Services\SchedulingService;
use App\Support\Clock;
use App\Support\Database;

/**
 * Landing pages.
 */
final class DashboardController extends Controller
{
    public function index()
    {
        $user = $this->user();
        $uid = $user !== null ? (int) $user['id'] : 0;

        try {
            SchedulingService::refreshRequirementStatuses();
        } catch (\Throwable $e) {
            // The dashboard must still render if status refresh fails.
        }

        // Director IT and Vice Chancellor get a deliberately small leadership
        // landing page: inspection overview charts and reports shared with them
        // by Manager IT. Their profile remains available from the shared layout.
        if (is_leadership_viewer($user)) {
            return $this->leadershipDashboard($uid);
        }

        $canSubmit = $this->can('inspections.submit');
        $canViewAll = $this->can('inspections.view_all');
        $canConfigure = $this->can('system.config');

        // An IT Executive keeps the personal dashboard even when reports.view
        // is present for accessing their own report area. University-wide
        // counters and block summaries are only for broader roles.
        $executiveOnly = $canSubmit && !$canViewAll && !$canConfigure;
        $showOrg = !$executiveOnly && ($canViewAll || $this->can('reports.view') || $canConfigure);

        $repository = new InspectionRepository();
        $myRequirements = $uid > 0 ? $repository->requirementsForUser($uid, $canSubmit) : [];
        // Missed work is visible for the record but is never offered for
        // reinspection; it stays out of the actionable queue.
        $myMissed = $uid > 0 ? $repository->missedRequirementsForUser($uid) : [];

        $myOverdue = 0;
        $myReinspection = 0;
        $claimable = 0;

        foreach ($myRequirements as $requirement) {
            $status = (string) ($requirement['status'] ?? '');
            if ($status === 'overdue') {
                $myOverdue++;
            }
            if ($status === 'reinspection_required') {
                $myReinspection++;
            }
            if (($requirement['assigned_exec_id'] ?? null) === null) {
                $claimable++;
            }
        }

        $mySubmitted = 0;
        $mySubmittedMonth = 0;

        if ($uid > 0) {
            try {
                $currentClause = InspectionRepository::currentClause('i');
                $mySubmitted = (int) Database::fetchValue(
                    "SELECT COUNT(*) FROM inspections i WHERE i.inspector_id = :uid AND " . $currentClause,
                    ['uid' => $uid]
                );
                $mySubmittedMonth = (int) Database::fetchValue(
                    "SELECT COUNT(*) FROM inspections i
                     WHERE i.inspector_id = :uid AND " . $currentClause . "
                       AND i.submitted_at >= DATE_FORMAT(NOW(), '%Y-%m-01')",
                    ['uid' => $uid]
                );
            } catch (\Throwable $e) {
                // Leave the counters at zero when the query cannot run.
            }
        }

        $org = $showOrg ? $this->operationStats() : [];
        $scopes = new DashboardScopeService();

        $stats = [
            'my_open'            => count($myRequirements),
            'my_overdue'         => $myOverdue,
            'my_reinspection'    => $myReinspection,
            'my_missed'          => count($myMissed),
            'claimable'          => $claimable,
            'my_submitted'       => $mySubmitted,
            'my_submitted_month' => $mySubmittedMonth,
            'open_damage'        => $showOrg
                ? (int) ($org['damage_open'] ?? 0)
                : $this->openDamageCount($executiveOnly ? $uid : null),
            'damage_critical'    => $showOrg ? (int) ($org['damage_critical'] ?? 0) : 0,
            'damage_by_severity' => $this->damageBySeverity($executiveOnly ? $uid : null),
        ];

        // The landing page is a quick glance, not a second register: four
        // rows keep the section compact for every role.
        $recentInspections = $showOrg
            ? array_slice($org['recent_inspections'] ?? [], 0, 4)
            : ($uid > 0 ? $repository->inspectionsForUser($uid, 4) : []);

        return $this->view('dashboard/index', [
            'title'               => 'Dashboard',
            'user'                => $user,
            'stats'               => $stats,
            'org'                 => $org,
            'showOrg'             => $showOrg,
            'executiveOnly'       => $executiveOnly,
            'recentInspections'   => $recentInspections,
            'actionQueue'         => array_slice($myRequirements, 0, 7),
            'missedRequirements'  => array_slice($myMissed, 0, 5),
            'charts'              => $this->dashboardCharts($uid, $scopes, $org['by_block'] ?? []),
            'canStartInspections' => $canSubmit,
        ]);
    }

    /**
     * Compact leadership landing page for Director IT and Vice Chancellor.
     *
     * The data is university-wide by design, but the page deliberately avoids
     * operational queues: it only offers the overview charts and the shares
     * Manager IT has sent to this account.
     *
     * @return \App\Support\Response
     */
    private function leadershipDashboard(int $uid)
    {
        $ops = $this->operationStats();

        $blocks = (new BlockRepository())->allActive();
        try {
            $labs = Database::fetchAll(
                "SELECT l.id, l.block_id, l.code, l.name, b.code AS block_code
                   FROM labs l
                   INNER JOIN blocks b ON b.id = l.block_id
                  WHERE l.is_active = 1 AND l.deleted_at IS NULL
                    AND b.is_active = 1 AND b.deleted_at IS NULL
                  ORDER BY b.code ASC, l.code ASC"
            );
        } catch (\Throwable $e) {
            $labs = [];
        }

        $shares = [];
        if ($uid > 0 && $this->can('reports.view_shared')) {
            try {
                $shares = (new ReportShareRepository())->receivedFromCreatorRole($uid, 'manager_it', 8);
            } catch (\Throwable $e) {
                $shares = [];
            }
        }

        return $this->view('dashboard/leadership', [
            'title'    => 'Leadership dashboard',
            'metrics'  => [
                'active_blocks'     => count($blocks),
                'active_labs'       => count($labs),
                'open_requirements' => (int) ($ops['requirements_open'] ?? 0),
                'pass_rate_30d'     => $ops['pass_rate_30d'],
            ],
            'charts'   => $this->leadershipCharts($uid, $blocks),
            'shares'   => $shares,
        ]);
    }

    /**
     * Leadership charts covering every active block and the busiest active labs.
     * This intentionally does not use the share-derived RELATED scope: the
     * leadership overview covers the whole estate.
     *
     * @param array<int,array<string,mixed>> $blocks
     * @return array<string,mixed>
     */
    private function leadershipCharts(int $userId, array $blocks): array
    {
        $charts = ['scope' => 'leadership', 'items' => []];
        $items = array_merge(
            $this->leadershipBlockCharts($blocks),
            $this->currentWeekChart('dashboard-chart-leadership-current-week', 0),
            $this->labWorkloadChart('dashboard-chart-leadership-labs')
        );

        $visibility = new DashboardChartService();
        foreach ($items as $item) {
            if ($visibility->isVisible((string) ($item['key'] ?? ''), $userId)) {
                $charts['items'][] = $item;
            }
        }

        return $charts;
    }

    /**
     * @param array<int,array<string,mixed>> $blocks
     * @return array<int,array<string,mixed>>
     */
    private function leadershipBlockCharts(array $blocks): array
    {
        $blockMap = [];
        foreach ($blocks as $block) {
            $id = (int) ($block['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $blockMap[$id] = [
                'label'   => (string) ($block['code'] ?? '—'),
                'open'    => 0,
                'overdue' => 0,
                'missed'  => 0,
                'pass'    => 0,
                'fail'    => 0,
            ];
        }

        if ($blockMap === []) {
            return [];
        }

        [$blockIn, $blockParams] = $this->leadershipInClause('leb_block', array_keys($blockMap));

        try {
            $rows = Database::fetchAll(
                "SELECT r.block_id,
                        SUM(CASE WHEN r.status IN ('pending','overdue','reinspection_required') THEN 1 ELSE 0 END) AS open_count,
                        SUM(CASE WHEN r.status = 'overdue' THEN 1 ELSE 0 END) AS overdue_count,
                        SUM(CASE WHEN r.status = 'missed' THEN 1 ELSE 0 END) AS missed_count
                   FROM inspection_requirements r
                   JOIN inspection_periods p ON p.id = r.period_id
                  WHERE p.superseded_at IS NULL
                    AND r.block_id IN (" . $blockIn . ")
                  GROUP BY r.block_id",
                $blockParams
            );

            foreach ($rows as $row) {
                $blockId = (int) ($row['block_id'] ?? 0);
                if (!isset($blockMap[$blockId])) {
                    continue;
                }
                $blockMap[$blockId]['open'] += (int) ($row['open_count'] ?? 0);
                $blockMap[$blockId]['overdue'] += (int) ($row['overdue_count'] ?? 0);
                $blockMap[$blockId]['missed'] += (int) ($row['missed_count'] ?? 0);
            }
        } catch (\Throwable $e) {
            // Active blocks are still shown with zero counters.
        }

        try {
            $rows = Database::fetchAll(
                "SELECT l.block_id, i.result, COUNT(*) AS cnt
                   FROM inspections i
                   INNER JOIN labs l ON l.id = i.lab_id
                  WHERE " . InspectionRepository::currentClause('i') . "
                    AND i.result IN ('pass','fail')
                    AND i.submitted_at >= (NOW() - INTERVAL 30 DAY)
                    AND l.is_active = 1 AND l.deleted_at IS NULL
                    AND l.block_id IN (" . $blockIn . ")
                  GROUP BY l.block_id, i.result",
                $blockParams
            );

            foreach ($rows as $row) {
                $blockId = (int) ($row['block_id'] ?? 0);
                $result = (string) ($row['result'] ?? '');
                if (!isset($blockMap[$blockId]) || !in_array($result, ['pass', 'fail'], true)) {
                    continue;
                }
                $blockMap[$blockId][$result] += (int) ($row['cnt'] ?? 0);
            }
        } catch (\Throwable $e) {
            // Keep the result series at zero.
        }

        $note = 'Open includes overdue work; overdue is highlighted as a subset.';

        return [
            [
                'id'    => 'dashboard-chart-leadership-blocks',
                'key'   => 'leadership_requirements_by_block',
                'title' => 'Requirements by block · all active blocks',
                'type'  => 'bar',
                'labels' => array_column($blockMap, 'label'),
                'series' => [
                    ['label' => 'Open', 'values' => array_column($blockMap, 'open'), 'color' => '#2a7fde'],
                    ['label' => 'Overdue', 'values' => array_column($blockMap, 'overdue'), 'color' => '#e0a23a'],
                    ['label' => 'Missed', 'values' => array_column($blockMap, 'missed'), 'color' => '#e06a6a'],
                ],
                'note'  => $note,
            ],
            [
                'id'    => 'dashboard-chart-leadership-results-by-block',
                'key'   => 'leadership_results_by_block',
                'title' => 'Submission results by block · last 30 days',
                'type'  => 'bar',
                'labels' => array_column($blockMap, 'label'),
                'series' => [
                    ['label' => 'Pass', 'values' => array_column($blockMap, 'pass'), 'color' => '#3fbf7f'],
                    ['label' => 'Fail', 'values' => array_column($blockMap, 'fail'), 'color' => '#e06a6a'],
                ],
            ],
        ];
    }

    /**
     * Readable lab workload view: a ranked table with exact counts and a 100%
     * stacked mix bar per active lab. Open work includes overdue, so the bar
     * splits it into on-track and overdue before adding missed work once.
     *
     * @return array<int,array<string,mixed>>
     */
    private function labWorkloadChart(string $id): array
    {
        try {
            $labs = Database::fetchAll(
                "SELECT l.id, l.code, b.code AS block_code
                   FROM labs l
                   LEFT JOIN blocks b ON b.id = l.block_id
                  WHERE l.is_active = 1 AND l.deleted_at IS NULL
                  ORDER BY b.code ASC, l.code ASC"
            );
        } catch (\Throwable $e) {
            return [];
        }

        if ($labs === []) {
            return [];
        }

        $labMap = [];
        foreach ($labs as $lab) {
            $idValue = (int) ($lab['id'] ?? 0);
            if ($idValue <= 0) {
                continue;
            }
            $blockCode = trim((string) ($lab['block_code'] ?? ''));
            $labCode = trim((string) ($lab['code'] ?? '—'));
            $labMap[$idValue] = [
                'label'   => $blockCode !== '' ? $blockCode . ' / ' . $labCode : $labCode,
                'open'    => 0,
                'overdue' => 0,
                'missed'  => 0,
            ];
        }

        if ($labMap === []) {
            return [];
        }

        [$labIn, $labParams] = $this->leadershipInClause('lab_workload', array_keys($labMap));

        try {
            $rows = Database::fetchAll(
                "SELECT r.lab_id,
                        SUM(CASE WHEN r.status IN ('pending','overdue','reinspection_required') THEN 1 ELSE 0 END) AS open_count,
                        SUM(CASE WHEN r.status = 'overdue' THEN 1 ELSE 0 END) AS overdue_count,
                        SUM(CASE WHEN r.status = 'missed' THEN 1 ELSE 0 END) AS missed_count
                   FROM inspection_requirements r
                   JOIN inspection_periods p ON p.id = r.period_id
                  WHERE p.superseded_at IS NULL
                    AND r.lab_id IN (" . $labIn . ")
                  GROUP BY r.lab_id",
                $labParams
            );

            foreach ($rows as $row) {
                $labId = (int) ($row['lab_id'] ?? 0);
                if (!isset($labMap[$labId])) {
                    continue;
                }
                $labMap[$labId]['open'] += (int) ($row['open_count'] ?? 0);
                $labMap[$labId]['overdue'] += (int) ($row['overdue_count'] ?? 0);
                $labMap[$labId]['missed'] += (int) ($row['missed_count'] ?? 0);
            }
        } catch (\Throwable $e) {
            // Keep the active labs with zero counters.
        }

        // Busiest labs first, but no truncation: the table is a complete view
        // of every registered active lab, with zero-workload labs included.
        uasort($labMap, static function (array $left, array $right): int {
            $leftTotal = (int) ($left['open'] ?? 0) + (int) ($left['missed'] ?? 0);
            $rightTotal = (int) ($right['open'] ?? 0) + (int) ($right['missed'] ?? 0);
            $compare = $rightTotal <=> $leftTotal;
            if ($compare !== 0) {
                return $compare;
            }

            return strcmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
        });

        $rows = [];
        foreach ($labMap as $lab) {
            $open = max(0, (int) ($lab['open'] ?? 0));
            $overdue = min($open, max(0, (int) ($lab['overdue'] ?? 0)));
            $missed = max(0, (int) ($lab['missed'] ?? 0));
            $onTrack = max(0, $open - $overdue);
            $workload = $onTrack + $overdue + $missed;

            $onTrackPercent = $workload > 0 ? round(($onTrack * 100) / $workload, 2) : 0.0;
            $overduePercent = $workload > 0 ? round(($overdue * 100) / $workload, 2) : 0.0;
            $missedPercent = $workload > 0 ? round(100 - $onTrackPercent - $overduePercent, 2) : 0.0;

            // Keep the displayed segments at exactly 100% even when rounding
            // would otherwise leave a sliver in a genuinely empty category.
            if ($missed === 0) {
                $missedPercent = 0.0;
                $overduePercent = $workload > 0 ? round(100 - $onTrackPercent, 2) : 0.0;
            } elseif ($overdue === 0) {
                $overduePercent = 0.0;
                $missedPercent = $workload > 0 ? round(100 - $onTrackPercent, 2) : 0.0;
            } elseif ($onTrack === 0) {
                $onTrackPercent = 0.0;
                $missedPercent = $workload > 0 ? round(100 - $overduePercent, 2) : 0.0;
            }

            $rows[] = [
                'label'            => (string) ($lab['label'] ?? '—'),
                'open'             => $open,
                'overdue'          => $overdue,
                'missed'           => $missed,
                'on_track'         => $onTrack,
                'workload'         => $workload,
                'on_track_percent' => $onTrackPercent,
                'overdue_percent'  => $overduePercent,
                'missed_percent'   => $missedPercent,
            ];
        }

        return [[
            'id'       => $id,
            'key'      => 'requirements_by_lab',
            'title'    => 'Lab workload · all active labs',
            'type'     => 'table',
            'rowCount' => count($rows),
            'columns'  => [
                ['key' => 'rank', 'label' => '#'],
                ['key' => 'lab', 'label' => 'Lab'],
                ['key' => 'workload', 'label' => 'Workload mix'],
                ['key' => 'open', 'label' => 'Open'],
                ['key' => 'overdue', 'label' => 'Overdue'],
                ['key' => 'missed', 'label' => 'Missed'],
            ],
            'rows'     => $rows,
            'note'     => 'All active labs, busiest first. Each 100% bar reads on-track / overdue / missed; Open includes overdue and is shown as blue + amber, so no count is doubled.',
        ]];
    }

    /**
     * One combined chart for the current university working week (Monday–Friday).
     * Requirements belong to the week of their due date; results belong to the
     * week they were submitted. Passing a user id applies that user's normal
     * dashboard scope, while 0 gives the estate-wide leadership view.
     *
     * @return array<int,array<string,mixed>>
     */
    private function currentWeekChart(string $id, int $userId): array
    {
        $weekStart = SchedulingService::startOfWeek(Clock::nowLocal(), 1);
        // Exclusive upper bound: Saturday 00:00, so Friday's 21:00 close is the
        // last working moment and Saturday/Sunday never count toward the week.
        $weekEnd = $weekStart->modify('+5 days');
        $weekStartUtc = Clock::toDatabase($weekStart);
        $weekEndUtc = Clock::toDatabase($weekEnd);

        $counts = [
            'open'    => 0,
            'overdue' => 0,
            'missed'  => 0,
            'pass'    => 0,
            'fail'    => 0,
        ];

        $scopes = new DashboardScopeService();
        [$requirementWhere, $requirementParams] = $userId > 0
            ? $scopes->predicate($userId, 'requirements', 'r')
            : ['1=1', []];
        $requirementParams['cw_week_start'] = $weekStartUtc;
        $requirementParams['cw_week_end'] = $weekEndUtc;

        try {
            $rows = Database::fetchAll(
                "SELECT r.status, COUNT(*) AS cnt
                   FROM inspection_requirements r
                   JOIN inspection_periods p ON p.id = r.period_id
                  WHERE p.superseded_at IS NULL
                    AND r.status IN ('pending','overdue','reinspection_required','missed')
                    AND r.due_at >= :cw_week_start
                    AND r.due_at < :cw_week_end
                    AND (" . $requirementWhere . ")
                  GROUP BY r.status",
                $requirementParams
            );

            foreach ($rows as $row) {
                $status = (string) ($row['status'] ?? '');
                $count = (int) ($row['cnt'] ?? 0);

                if (in_array($status, ['pending', 'overdue', 'reinspection_required'], true)) {
                    $counts['open'] += $count;
                }
                if ($status === 'overdue') {
                    $counts['overdue'] += $count;
                }
                if ($status === 'missed') {
                    $counts['missed'] += $count;
                }
            }
        } catch (\Throwable $e) {
            // Keep the current-week counters at zero when a query fails.
        }

        [$inspectionWhere, $inspectionParams] = $userId > 0
            ? $scopes->predicate($userId, 'inspections', 'i')
            : ['1=1', []];
        $inspectionParams['cw_week_start'] = $weekStartUtc;
        $inspectionParams['cw_week_end'] = $weekEndUtc;

        try {
            $rows = Database::fetchAll(
                "SELECT i.result, COUNT(*) AS cnt
                   FROM inspections i
                  WHERE " . InspectionRepository::currentClause('i') . "
                    AND i.result IN ('pass','fail')
                    AND i.submitted_at >= :cw_week_start
                    AND i.submitted_at < :cw_week_end
                    AND (" . $inspectionWhere . ")
                  GROUP BY i.result",
                $inspectionParams
            );

            foreach ($rows as $row) {
                $result = (string) ($row['result'] ?? '');
                if ($result === 'pass' || $result === 'fail') {
                    $counts[$result] += (int) ($row['cnt'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // Keep the result counters at zero when a query fails.
        }

        $weekLabel = $weekStart->format('d/m/Y') . ' – ' . $weekStart->modify('+4 days')->format('d/m/Y');

        return [[
            'id'        => $id,
            'key'       => 'current_week_overview',
            'title'     => 'Current week · ' . $weekLabel,
            'type'      => 'bar',
            'labels'    => ['Open', 'Overdue', 'Missed', 'Pass', 'Fail'],
            'values'    => array_values($counts),
            'colors'    => ['#2a7fde', '#e0a23a', '#e06a6a', '#3fbf7f', '#e06a6a'],
            'keepEmpty' => true,
        ]];
    }

    /**
     * @param array<int,int> $ids
     * @return array{0:string,1:array<string,int>}
     */
    private function leadershipInClause(string $prefix, array $ids): array
    {
        $params = [];
        $placeholders = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $index => $id) {
            $key = $prefix . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        return [$placeholders === [] ? '1 = 0' : implode(',', $placeholders), $params];
    }

    public function admin()
    {
        $users = new UserRepository();
        $roles = new RoleRepository();
        $audit = new AuditRepository();
        $scopes = new DashboardScopeService();
        $uid = (int) ($this->user()['id'] ?? 0);

        $recent = $this->can('audit.view')
            ? $audit->paginate([], 10, 0)['items']
            : [];

        return $this->view('dashboard/admin', [
            'title'           => 'Administration',
            'counts'          => [
                'users'       => $users->countAll(),
                'activeUsers' => $users->countActive(),
                'owners'      => $users->countActiveOwners(),
                'roles'       => count($roles->all()),
                'auditToday'  => $audit->countSince(gmdate('Y-m-d') . ' 00:00:00'),
            ],
            'ops'             => $this->operationStats(),
            'charts'          => $this->dashboardCharts($uid, $scopes, $ops['by_block'] ?? []),
            'recentAudit'     => $recent,
            'databaseVersion' => Database::version(),
        ]);
    }

    /**
     * Analytics always use the same remit as the signed-in user's dashboard.
     *
     * @param array<int,array<string,mixed>> $byBlock
     * @return array<string,mixed>
     */
    private function dashboardCharts(int $userId, DashboardScopeService $scopes, array $byBlock = []): array
    {
        $charts = [
            'scope' => $scopes->scopeCode($userId),
            'items' => [],
        ];
        $visibility = new DashboardChartService();

        // "Open" is the umbrella count used by the dashboard card and the
        // register filter: pending, overdue and reinspection-required work.
        // Overdue is shown as a highlighted subset, not a separate closed
        // state, so the status and block charts use the same numbers.
        $requirementCounts = ['open' => 0, 'overdue' => 0, 'missed' => 0];
        [$where, $params] = $scopes->predicate($userId, 'requirements', 'r');

        try {
            $rows = Database::fetchAll(
                "SELECT r.status, COUNT(*) AS cnt
                 FROM inspection_requirements r
                 JOIN inspection_periods p ON p.id = r.period_id
                 WHERE p.superseded_at IS NULL
                   AND r.status IN ('pending','overdue','reinspection_required','missed')
                   AND (" . $where . ")
                 GROUP BY r.status",
                $params
            );

            foreach ($rows as $row) {
                $status = (string) ($row['status'] ?? '');
                $count = (int) ($row['cnt'] ?? 0);

                if (in_array($status, ['pending', 'overdue', 'reinspection_required'], true)) {
                    $requirementCounts['open'] += $count;
                }
                if ($status === 'overdue') {
                    $requirementCounts['overdue'] += $count;
                }
                if ($status === 'missed') {
                    $requirementCounts['missed'] += $count;
                }
            }
        } catch (\Throwable $e) {
            // An empty chart is safer than a broken dashboard.
        }

        $charts['items'][] = [
            'id'     => 'dashboard-chart-requirements',
            'key'    => 'requirements_by_status',
            'title'  => 'Requirements by status',
            'type'   => 'bar',
            'labels' => ['Open', 'Overdue', 'Missed'],
            'values' => array_values($requirementCounts),
            'colors' => ['#2a7fde', '#e0a23a', '#e06a6a'],
            'note'   => 'Open includes overdue work; overdue is highlighted as a subset.',
        ];

        foreach ($this->currentWeekChart('dashboard-chart-current-week', $userId) as $currentWeekChart) {
            $charts['items'][] = $currentWeekChart;
        }

        // The block breakdown used to be a table below the dashboard. It now
        // sits beside the other analytics as a grouped bar chart. All-zero
        // scopes are filtered out below, so an empty block set never draws.
        if ($byBlock !== []) {
            $blockLabels = [];
            $blockOpen = [];
            $blockOverdue = [];
            $blockMissed = [];

            foreach ($byBlock as $block) {
                $blockLabels[] = (string) ($block['code'] ?? '—');
                $blockOpen[] = (int) ($block['open_count'] ?? 0);
                $blockOverdue[] = (int) ($block['overdue_count'] ?? 0);
                $blockMissed[] = (int) ($block['missed_count'] ?? 0);
            }

            $charts['items'][] = [
                'id'     => 'dashboard-chart-requirements-by-block',
                'key'    => 'requirements_by_block',
                'title'  => 'Requirements by block',
                'type'   => 'bar',
                'labels' => $blockLabels,
                'series' => [
                    ['label' => 'Open', 'values' => $blockOpen, 'color' => '#2a7fde'],
                    ['label' => 'Overdue', 'values' => $blockOverdue, 'color' => '#e0a23a'],
                    ['label' => 'Missed', 'values' => $blockMissed, 'color' => '#e06a6a'],
                ],
            ];
        }

        $resultCounts = ['pass' => 0, 'fail' => 0];
        [$where, $params] = $scopes->predicate($userId, 'inspections', 'i');

        try {
            $rows = Database::fetchAll(
                "SELECT i.result, COUNT(*) AS cnt
                 FROM inspections i
                 WHERE " . InspectionRepository::currentClause('i') . "
                   AND i.result IN ('pass','fail')
                   AND i.submitted_at >= (NOW() - INTERVAL 30 DAY)
                   AND (" . $where . ")
                 GROUP BY i.result",
                $params
            );

            foreach ($rows as $row) {
                $result = (string) ($row['result'] ?? '');
                if (array_key_exists($result, $resultCounts)) {
                    $resultCounts[$result] = (int) ($row['cnt'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // Keep the default zeros.
        }

        $charts['items'][] = [
            'id'     => 'dashboard-chart-results',
            'key'    => 'submitted_results',
            'title'  => 'Submitted results · last 30 days',
            'type'   => 'bar',
            'labels' => ['Pass', 'Fail'],
            'values' => array_values($resultCounts),
            'colors' => ['#3fbf7f', '#e06a6a'],
        ];

        $severityCounts = ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
        [$where, $params] = $scopes->predicate($userId, 'damage', 'd');

        try {
            $rows = Database::fetchAll(
                "SELECT d.severity, COUNT(*) AS cnt
                 FROM damage_reports d
                 WHERE d.status IN ('reported','under_review','in_progress')
                   AND (" . $where . ")
                 GROUP BY d.severity",
                $params
            );

            foreach ($rows as $row) {
                $severity = (string) ($row['severity'] ?? '');
                if (array_key_exists($severity, $severityCounts)) {
                    $severityCounts[$severity] = (int) ($row['cnt'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // Keep the default zeros.
        }

        $charts['items'][] = [
            'id'     => 'dashboard-chart-damage',
            'key'    => 'open_damage',
            'title'  => 'Open damage by severity',
            'type'   => 'doughnut',
            'labels' => ['Low', 'Medium', 'High', 'Critical'],
            'values' => array_values($severityCounts),
            'colors' => ['#5fa8ff', '#e0c04a', '#ee8b45', '#e06a6a'],
        ];

        $monthKeys = [];
        $monthLabels = [];
        $trendCounts = [];
        for ($i = 5; $i >= 0; $i--) {
            $key = gmdate('Y-m', strtotime('first day of -' . $i . ' month'));
            $monthKeys[] = $key;
            $monthLabels[$key] = gmdate('M', strtotime($key . '-01'));
            $trendCounts[$key] = 0;
        }

        [$where, $params] = $scopes->predicate($userId, 'inspections', 'i');

        try {
            $rows = Database::fetchAll(
                "SELECT DATE_FORMAT(i.submitted_at, '%Y-%m') AS ym, COUNT(*) AS cnt
                 FROM inspections i
                 WHERE " . InspectionRepository::currentClause('i') . "
                   AND i.submitted_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
                   AND (" . $where . ")
                 GROUP BY ym
                 ORDER BY ym ASC",
                $params
            );

            foreach ($rows as $row) {
                $key = (string) ($row['ym'] ?? '');
                if (array_key_exists($key, $trendCounts)) {
                    $trendCounts[$key] = (int) ($row['cnt'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // Keep the month labels with zero values.
        }

        $trendLabels = [];
        $trendValues = [];
        foreach ($monthKeys as $key) {
            $trendLabels[] = $monthLabels[$key];
            $trendValues[] = $trendCounts[$key];
        }

        $charts['items'][] = [
            'id'     => 'dashboard-chart-trend',
            'key'    => 'submission_trend',
            'title'  => 'Submission trend · last 6 months',
            'type'   => 'line',
            'labels' => $trendLabels,
            'values' => $trendValues,
            'colors' => ['#5fa8ff'],
        ];

        // Manager IT, System Administrators and explicitly selected users get
        // the same ranked lab workload table as the leadership dashboard.
        if ($visibility->isVisible('requirements_by_lab', $userId)) {
            foreach ($this->labWorkloadChart('dashboard-chart-labs') as $labChart) {
                $charts['items'][] = $labChart;
            }
        }

        // Disabled charts and charts outside the built-in role audience are
        // hidden. All-zero charts carry no information and are hidden too,
        // except complete views such as the lab table and the current-week
        // summary, where zero is a useful answer for the selected period.
        $charts['items'] = array_values(array_filter(
            $charts['items'],
            static function (array $chart) use ($visibility, $userId): bool {
                if (!$visibility->isVisible((string) ($chart['key'] ?? ''), $userId)) {
                    return false;
                }

                if (($chart['type'] ?? '') === 'table' || !empty($chart['keepEmpty'])) {
                    return true;
                }

                if (isset($chart['series']) && is_array($chart['series'])) {
                    foreach ($chart['series'] as $series) {
                        if (array_sum(array_map('intval', (array) ($series['values'] ?? []))) > 0) {
                            return true;
                        }
                    }

                    return false;
                }

                return array_sum(array_map('intval', (array) ($chart['values'] ?? []))) > 0;
            }
        ));

        return $charts;
    }

    /**
     * Organisation-wide operational counters shared by both dashboards.
     *
     * @return array<string,mixed>
     */
    private function operationStats(): array
    {
        $stats = [
            'requirements_open'        => 0,
            'requirements_overdue'     => 0,
            'requirements_missed'      => 0,
            'requirements_unassigned'  => 0,
            'damage_open'              => 0,
            'damage_critical'          => 0,
            'damage_by_severity'       => $this->damageBySeverity(),
            'inspections_today'        => 0,
            'inspections_week'         => 0,
            'pass_rate_30d'            => null,
            'by_block'                 => [],
            'recent_inspections'       => [],
        ];

        try {
            // Counts must use the same active-period rule as the dashboard
            // charts and report lists. Otherwise a deleted or superseded
            // period leaves its requirements counted on the cards while the
            // missed/outstanding list correctly shows none.
            $stats['requirements_open'] = (int) Database::fetchValue(
                "SELECT COUNT(*)
                   FROM inspection_requirements r
                   JOIN inspection_periods p ON p.id = r.period_id
                  WHERE p.superseded_at IS NULL
                    AND r.status IN ('pending','overdue','reinspection_required')"
            );
            $stats['requirements_overdue'] = (int) Database::fetchValue(
                "SELECT COUNT(*)
                   FROM inspection_requirements r
                   JOIN inspection_periods p ON p.id = r.period_id
                  WHERE p.superseded_at IS NULL
                    AND r.status = 'overdue'"
            );
            $stats['requirements_missed'] = (int) Database::fetchValue(
                "SELECT COUNT(*)
                   FROM inspection_requirements r
                   JOIN inspection_periods p ON p.id = r.period_id
                  WHERE p.superseded_at IS NULL
                    AND r.status = 'missed'"
            );
            $stats['requirements_unassigned'] = (int) Database::fetchValue(
                "SELECT COUNT(*)
                   FROM inspection_requirements r
                   JOIN inspection_periods p ON p.id = r.period_id
                  WHERE p.superseded_at IS NULL
                    AND r.assigned_exec_id IS NULL
                    AND r.status IN ('pending','overdue','reinspection_required')"
            );
        } catch (\Throwable $e) {
            // Keep defaults.
        }

        try {
            $stats['damage_open'] = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM damage_reports
                 WHERE status IN ('reported','under_review','in_progress')"
            );
            $stats['damage_critical'] = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM damage_reports
                 WHERE status IN ('reported','under_review','in_progress')
                   AND severity IN ('high','critical')"
            );
        } catch (\Throwable $e) {
            // Keep defaults.
        }

        try {
            $currentClause = InspectionRepository::currentClause('i');
            $stats['inspections_today'] = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM inspections i
                 WHERE " . $currentClause . " AND DATE(i.submitted_at) = CURDATE()"
            );
            $stats['inspections_week'] = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM inspections i
                 WHERE " . $currentClause . " AND i.submitted_at >= (NOW() - INTERVAL 7 DAY)"
            );

            $recentTotal = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM inspections i
                 WHERE " . $currentClause . " AND i.submitted_at >= (NOW() - INTERVAL 30 DAY)"
            );
            $recentPass = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM inspections i
                 WHERE " . $currentClause . " AND i.result = 'pass'
                   AND i.submitted_at >= (NOW() - INTERVAL 30 DAY)"
            );
            $stats['pass_rate_30d'] = $recentTotal > 0
                ? (int) round($recentPass * 100 / $recentTotal)
                : null;
        } catch (\Throwable $e) {
            // Keep defaults.
        }

        try {
            $stats['by_block'] = Database::fetchAll(
                "SELECT b.id, b.code, b.name,
                        SUM(CASE WHEN r.status IN ('pending','overdue','reinspection_required') THEN 1 ELSE 0 END) AS open_count,
                        SUM(CASE WHEN r.status = 'overdue' THEN 1 ELSE 0 END) AS overdue_count,
                        SUM(CASE WHEN r.status = 'missed' THEN 1 ELSE 0 END) AS missed_count
                 FROM inspection_requirements r
                 INNER JOIN inspection_periods p ON p.id = r.period_id
                 INNER JOIN blocks b ON b.id = r.block_id
                 WHERE p.superseded_at IS NULL
                 GROUP BY b.id, b.code, b.name
                 HAVING open_count > 0 OR overdue_count > 0 OR missed_count > 0
                 ORDER BY overdue_count DESC, open_count DESC, b.code ASC
                 LIMIT 8"
            );
        } catch (\Throwable $e) {
            // Keep defaults.
        }

        $stats['recent_inspections'] = $this->recentInspections(6);

        return $stats;
    }

    /**
     * @return array<string,int>
     */
    private function damageBySeverity(?int $userId = null): array
    {
        $counts = ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
        $params = [];
        $scope = '';

        if ($userId !== null) {
            $scope = ' AND reported_by = :uid';
            $params['uid'] = $userId;
        }

        try {
            $rows = Database::fetchAll(
                "SELECT severity, COUNT(*) AS cnt
                 FROM damage_reports
                 WHERE status IN ('reported','under_review','in_progress')" . $scope . "
                 GROUP BY severity",
                $params
            );

            foreach ($rows as $row) {
                $severity = (string) ($row['severity'] ?? '');
                if (array_key_exists($severity, $counts)) {
                    $counts[$severity] = (int) ($row['cnt'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // Keep defaults.
        }

        return $counts;
    }

    private function openDamageCount(?int $userId = null): int
    {
        $params = [];
        $scope = '';

        if ($userId !== null) {
            $scope = ' AND reported_by = :uid';
            $params['uid'] = $userId;
        }

        try {
            return (int) Database::fetchValue(
                "SELECT COUNT(*) FROM damage_reports
                 WHERE status IN ('reported','under_review','in_progress')" . $scope,
                $params
            );
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function recentInspections(int $limit = 6): array
    {
        $limit = max(1, $limit);

        try {
            return Database::fetchAll(
                'SELECT i.id, i.inspector_id, i.reference_number, i.inspection_date, i.result, i.status,
                        l.code AS lab_code, l.name AS lab_name,
                        b.code AS block_code, b.name AS block_name,
                        u.full_name AS inspector_name,
                        ' . InspectionRepository::overdueFlagClause() . ' AS overdue_flag
                 FROM inspections i
                 INNER JOIN labs l ON l.id = i.lab_id
                 INNER JOIN blocks b ON b.id = i.block_id
                 INNER JOIN users u ON u.id = i.inspector_id
                 LEFT JOIN inspection_periods p ON p.id = i.period_id
                 WHERE ' . InspectionRepository::currentClause('i') . '
                 ORDER BY i.submitted_at DESC
                 LIMIT ' . $limit
            );
        } catch (\Throwable $e) {
            return [];
        }
    }
}
