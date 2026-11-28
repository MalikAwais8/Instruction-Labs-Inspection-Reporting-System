<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AssignmentRepository;
use App\Models\BlockRepository;
use App\Models\InspectionRepository;
use App\Models\ReportGenerationRepository;
use App\Models\ReportShareRepository;
use App\Models\UserRepository;
use App\Services\AuditService;
use App\Services\PdfSettings;
use App\Services\ReportLifecycleService;
use App\Services\ReportRecipientService;
use App\Services\ReportScopeService;
use App\Services\SettingService;
use App\Services\UserVisibilityService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

final class ReportController extends Controller
{
    /** The eight report types offered in the report centre. */
    private const REPORT_TYPES = ['weekly', 'damage', 'block', 'lab_history', 'compliance', 'outstanding', 'failures', 'quick_assets'];

    /** One-time, per-user handoff from “Share this view” on a report screen. */
    private const SHARE_VIEW_SESSION_KEY = 'reports.share_view_handoff';
    private const SHARE_VIEW_DEFAULTS_KEY = 'reports.share_view_defaults';
    private const SHARE_VIEW_TTL = 600;

    /**
     * Applied report filters are stored per user and report type. They are
     * never copied from a URL, so one executive's range cannot appear on
     * another executive's screen.
     */
    private const REPORT_FILTERS_SESSION_KEY = 'reports.applied_filters';

    /** @var array{restricted:bool,block_ids:array<int,int>,lab_ids:array<int,int>}|null */
    private ?array $areaScopeCache = null;

    public function __construct(
        private ReportShareRepository $shares = new ReportShareRepository(),
        private ReportGenerationRepository $generations = new ReportGenerationRepository(),
        private ReportLifecycleService $lifecycle = new ReportLifecycleService(),
        private ReportRecipientService $recipients = new ReportRecipientService(),
        private ReportScopeService $scope = new ReportScopeService(),
        private BlockRepository $blocks = new BlockRepository(),
        private UserRepository $users = new UserRepository(),
        private UserVisibilityService $visibility = new UserVisibilityService(),
        private AssignmentRepository $assignments = new AssignmentRepository()
    ) {
        // Reports display timestamps in the university timezone configured by the administrator.
        SettingService::bootClock();
    }

    public function index()
    {
        \App\Services\SchedulingService::refreshRequirementStatuses();
        $manageAllShares = $this->can('reports.manage_shares') || $this->can('reports.delete_any');
        $perPage = 25;
        $sharePage = max(1, (int) $this->query('share_page', 1));
        $generationPage = max(1, (int) $this->query('generation_page', 1));
        // Director IT and Vice Chancellor only work from Manager IT shares, so their report
        // centre uses the same narrowed list as their leadership dashboard.
        $sharesResult = is_leadership_viewer($this->user())
            ? $this->shares->paginateReceivedFromCreatorRole(
                (int) $this->userId(),
                'manager_it',
                $perPage,
                ($sharePage - 1) * $perPage
            )
            : $this->shares->paginate($perPage, ($sharePage - 1) * $perPage, $manageAllShares, (int) $this->userId());
        $generationsResult = $this->generations->paginate($perPage, ($generationPage - 1) * $perPage, $this->can('reports.delete_any'), (int) $this->userId());
        $shares = $sharesResult['items'];
        $generations = $generationsResult['items'];

        $recipients = $this->reportRecipients();
        $executiveScope = $this->scope->isExecutiveOnly((int) $this->userId());
        $areaScope = $this->shareAreaScope();

        // Share defaults are per user and never read from arbitrary query
        // parameters, so a copied filtered URL cannot prefill another account.
        $dateDefaults = $this->defaultDateRange();
        $shareDefaults = [
            'report_type' => 'weekly',
            'from'        => $dateDefaults['from'],
            'to'          => $dateDefaults['to'],
            'block_id'    => '',
            'lab_id'      => '',
            'exec_id'     => $executiveScope ? $this->clampExecutiveId((int) $this->userId()) : '',
            'status'      => '',
            'result'      => '',
        ];

        $defaultsKey = self::SHARE_VIEW_DEFAULTS_KEY . '.' . (int) $this->userId();
        $pendingDefaults = Session::get($defaultsKey);
        if (is_array($pendingDefaults)) {
            $shareDefaults = array_merge($shareDefaults, $pendingDefaults);
            Session::forget($defaultsKey);
        }

        $handoffToken = trim((string) ($_GET['share_view'] ?? ''));
        if ($handoffToken !== '') {
            $handoffFilters = $this->consumeShareViewHandoff($handoffToken);
            if ($handoffFilters !== null) {
                // Carry the filters across the redirect without leaving them in
                // the URL. The redirected request consumes and clears this.
                Session::put($defaultsKey, $handoffFilters);
            }

            // Always remove the one-time token from the address bar.
            return $this->redirectTo(route('reports.index') . '#share');
        }

        if (!in_array($shareDefaults['report_type'], self::REPORT_TYPES, true)) {
            $shareDefaults['report_type'] = 'weekly';
        }
        $shareDefaults = $this->clampAreaFilters($shareDefaults, $areaScope);

        $blocks = $this->blocks->allActive();
        $labs = [];
        $executives = [];
        try {
            $labs = Database::fetchAll(
                "SELECT l.id, l.block_id, l.code, l.name FROM labs l
                 WHERE l.is_active = 1 AND l.deleted_at IS NULL
                 ORDER BY l.code ASC LIMIT 300"
            );
            // One shared visibility matrix for all general account pickers.
            // Report share recipients intentionally use a separate service.
            $executives = $this->visibility->visible((int) $this->userId(), true);
        } catch (\Throwable $e) {
        }

        if ($areaScope['restricted']) {
            $blocks = array_values(array_filter(
                $blocks,
                static fn (array $block): bool => in_array((int) ($block['id'] ?? 0), $areaScope['block_ids'], true)
            ));
            $labs = array_values(array_filter(
                $labs,
                static fn (array $lab): bool => in_array((int) ($lab['id'] ?? 0), $areaScope['lab_ids'], true)
            ));
        }

        return $this->view('reports/index', [
            'title'          => 'Reports',
            'shares'         => $shares,
            'generations'    => $generations,
            'sharePaginator' => new Paginator($shares, (int) $sharesResult['total'], $perPage, $sharePage),
            'generationPaginator' => new Paginator($generations, (int) $generationsResult['total'], $perPage, $generationPage),
            'canGenerate'    => $this->can('reports.generate'),
            'canExport'      => $this->can('reports.export'),
            'canShare'       => $this->can('reports.share') && $this->can('reports.generate'),
            'canDeleteOwn'   => $this->can('reports.delete_own'),
            'canDeleteAny'   => $this->can('reports.delete_any'),
            'currentUserId'  => (int) ($this->userId() ?? 0),
            'isExecutiveScoped' => $executiveScope,
            'recipients'     => $recipients,
            'blocks'        => $blocks,
            'labs'          => $labs,
            'executives'    => $executives,
            'shareDefaults' => $shareDefaults,
        ]);
    }

    /**
     * Report screens and share snapshots use the same date window when the
     * caller supplies no dates. Keeping both keys present also prevents the
     * dataset queries from reading missing array entries.
     *
     * @return array{from:string,to:string}
     */
    private function defaultDateRange(): array
    {
        return [
            'from' => gmdate('Y-m-d', strtotime('-30 days')),
            'to'   => gmdate('Y-m-d'),
        ];
    }

    /**
     * Normalise HTTP-supplied report filters so blank or omitted date fields
     * always resolve to the report centre's default 30-day window.
     *
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    private function normalizeFilters(array $input): array
    {
        $defaults = $this->defaultDateRange();
        $from = normalize_report_date($input['from'] ?? '');
        $to = normalize_report_date($input['to'] ?? '');

        $filters = [
            'from'     => $from ?? $defaults['from'],
            'to'       => $to ?? $defaults['to'],
            'block_id' => trim((string) ($input['block_id'] ?? '')),
            'lab_id'   => trim((string) ($input['lab_id'] ?? '')),
            'exec_id'  => $this->clampExecutiveId((int) trim((string) ($input['exec_id'] ?? ''))),
            'status'   => trim((string) ($input['status'] ?? '')),
            'result'   => trim((string) ($input['result'] ?? '')),
        ];

        return $this->clampAreaFilters($filters, $this->shareAreaScope());
    }

    /**
     * Keep the report executive filter inside the same account-visibility
     * matrix used by the other operational screens. A crafted id is cleared,
     * never silently widened.
     */
    private function clampExecutiveId(int $executiveId): string
    {
        if ($executiveId <= 0) {
            return '';
        }

        return in_array(
            $executiveId,
            $this->visibility->allowedIds((int) $this->userId(), true),
            true
        ) ? (string) $executiveId : '';
    }

    /**
     * Areas an IT Executive may choose in report filters and share forms.
     *
     * Block assignments include every lab in that block; lab assignments also
     * expose their parent block so the two selects stay consistent. Broader
     * roles keep the full catalogue because their report data is not scoped
     * to a personal assignment.
     *
     * @return array{restricted:bool,block_ids:array<int,int>,lab_ids:array<int,int>}
     */
    private function shareAreaScope(): array
    {
        if ($this->areaScopeCache !== null) {
            return $this->areaScopeCache;
        }

        $uid = (int) $this->userId();
        if ($uid <= 0 || !$this->scope->isExecutiveOnly($uid)) {
            return $this->areaScopeCache = [
                'restricted' => false,
                'block_ids'  => [],
                'lab_ids'    => [],
            ];
        }

        $assigned = $this->assignments->activeScopes($uid);
        $blockIds = $assigned['block_ids'];
        $labIds = $assigned['lab_ids'];

        try {
            $labs = Database::fetchAll(
                'SELECT id, block_id FROM labs WHERE is_active = 1 AND deleted_at IS NULL'
            );
            $labBlocks = [];
            foreach ($labs as $lab) {
                $labBlocks[(int) $lab['id']] = (int) ($lab['block_id'] ?? 0);
            }

            foreach ($labIds as $labId) {
                $blockId = $labBlocks[$labId] ?? 0;
                if ($blockId > 0 && !in_array($blockId, $blockIds, true)) {
                    $blockIds[] = $blockId;
                }
            }
            foreach ($blockIds as $blockId) {
                foreach ($labBlocks as $labId => $parentBlockId) {
                    if ($parentBlockId === $blockId && !in_array((int) $labId, $labIds, true)) {
                        $labIds[] = (int) $labId;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Keep the directly assigned ids when the catalogue cannot be read.
        }

        return $this->areaScopeCache = [
            'restricted' => true,
            'block_ids'  => array_values(array_unique($blockIds)),
            'lab_ids'    => array_values(array_unique($labIds)),
        ];
    }

    /**
     * Reject crafted block/lab ids before they reach a report query or a
     * frozen share snapshot. Blank values stay blank.
     *
     * @param array<string,mixed> $filters
     * @param array{restricted:bool,block_ids:array<int,int>,lab_ids:array<int,int>} $areaScope
     * @return array<string,mixed>
     */
    private function clampAreaFilters(array $filters, array $areaScope): array
    {
        if (!$areaScope['restricted']) {
            return $filters;
        }

        $blockId = (int) ($filters['block_id'] ?? 0);
        if ($blockId > 0 && !in_array($blockId, $areaScope['block_ids'], true)) {
            $filters['block_id'] = '';
        }

        $labId = (int) ($filters['lab_id'] ?? 0);
        if ($labId > 0 && !in_array($labId, $areaScope['lab_ids'], true)) {
            $filters['lab_id'] = '';
        }

        return $filters;
    }

    /**
     * Create a one-time, session-bound token for “Share this view”. No report
     * filters are placed in the URL, so the link cannot leak another user's
     * choices when copied or opened later.
     */
    private function shareViewQuery(string $type, array $filters): string
    {
        $token = bin2hex(random_bytes(16));
        $handoffs = Session::get(self::SHARE_VIEW_SESSION_KEY, []);
        if (!is_array($handoffs)) {
            $handoffs = [];
        }

        $now = time();
        foreach ($handoffs as $key => $entry) {
            if (!is_array($entry) || (int) ($entry['expires_at'] ?? 0) < $now) {
                unset($handoffs[$key]);
            }
        }

        $stored = $this->normalizeFilters($filters);
        $stored['report_type'] = in_array($type, self::REPORT_TYPES, true) ? $type : 'weekly';
        $handoffs[$token] = [
            'user_id'   => (int) $this->userId(),
            'filters'   => $stored,
            'expires_at' => $now + self::SHARE_VIEW_TTL,
        ];

        Session::put(self::SHARE_VIEW_SESSION_KEY, $handoffs);

        return http_build_query(['share_view' => $token], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Consume a “Share this view” token that belongs to the signed-in user.
     *
     * @return array<string,string>|null
     */
    private function consumeShareViewHandoff(string $token): ?array
    {
        $handoffs = Session::get(self::SHARE_VIEW_SESSION_KEY, []);
        if (!is_array($handoffs) || $token === '') {
            return null;
        }

        $entry = $handoffs[$token] ?? null;
        unset($handoffs[$token]);
        Session::put(self::SHARE_VIEW_SESSION_KEY, $handoffs);

        if (!is_array($entry)
            || (int) ($entry['user_id'] ?? 0) !== (int) $this->userId()
            || (int) ($entry['expires_at'] ?? 0) < time()
            || !is_array($entry['filters'] ?? null)
        ) {
            return null;
        }

        $filters = $this->normalizeFilters($entry['filters']);
        $type = (string) ($entry['filters']['report_type'] ?? 'weekly');
        $filters['report_type'] = in_array($type, self::REPORT_TYPES, true) ? $type : 'weekly';

        return $filters;
    }

    /**
     * Session slot for one user's applied filters on one report type.
     */
    private function filterSessionKey(string $type): string
    {
        return self::REPORT_FILTERS_SESSION_KEY . '.' . (int) $this->userId() . '.' . $type;
    }

    /**
     * Apply a filter form without putting the values in the URL. The redirect
     * keeps browser history and copied links free of another user's dates.
     */
    public function applyFilters()
    {
        $type = (string) $this->post('report_type', 'weekly');
        if (!in_array($type, self::REPORT_TYPES, true)) {
            $type = 'weekly';
        }

        $filters = $this->normalizeFilters($_POST);
        Session::put($this->filterSessionKey($type), $filters);

        return $this->redirect($this->reportRoute($type));
    }

    /**
     * Report screens and exports use filters saved by this user for this
     * report type, falling back to the shared 30-day default window.
     *
     * @return array<string,string>
     */
    private function filters(string $type): array
    {
        $stored = Session::get($this->filterSessionKey($type), []);
        $filters = $this->normalizeFilters(is_array($stored) ? $stored : []);

        return $this->scope->apply($filters, (int) $this->userId());
    }

    /**
     * @return array<string,string>
     */
    private function reportRouteMap(): array
    {
        return [
            'weekly'       => 'reports.weekly',
            'damage'       => 'reports.damage',
            'block'        => 'reports.block',
            'lab_history'  => 'reports.lab_history',
            'compliance'   => 'reports.compliance',
            'outstanding'  => 'reports.outstanding',
            'failures'     => 'reports.failures',
            'quick_assets' => 'reports.quick_assets',
        ];
    }

    private function reportRoute(string $type): string
    {
        $routes = $this->reportRouteMap();

        return $routes[$type] ?? 'reports.weekly';
    }

    /**
     * Share recipients are scoped by the signed-in user's role, never by an
     * open user list. See ReportRecipientService for the role matrix.
     *
     * @return array<int,array<string,mixed>>
     */
    private function reportRecipients(): array
    {
        return $this->recipients->visible((int) ($this->userId() ?? 0));
    }

    /**
     * @return array<int,int>
     */
    private function allowedRecipientIds(): array
    {
        return $this->recipients->allowedIds((int) ($this->userId() ?? 0));
    }

    /**
     * Type-ahead endpoint for the share form. Returns only users the current
     * role is allowed to share with, so the search cannot leak other roles.
     */
    public function recipientSuggestions()
    {
        if (!$this->can('reports.share') || !$this->can('reports.generate')) {
            throw new HttpException(403, 'You do not have permission to share reports.');
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        if ($query === '') {
            return $this->json(['results' => []]);
        }

        $results = [];
        foreach ($this->recipients->visible((int) ($this->userId() ?? 0), $query, 12) as $row) {
            $results[] = [
                'id'    => (int) $row['id'],
                'name'  => (string) $row['full_name'],
                'email' => (string) $row['email'],
                'role'  => (string) ($row['role_names'] ?? ''),
            ];
        }

        return $this->json(['results' => $results]);
    }

    /**
     * Filters as a readable sentence instead of raw JSON.
     */
    private function filterSummary(array $f): string
    {
        $from = report_date_display($f['from'] ?? '');
        $to = report_date_display($f['to'] ?? '');
        if ($from !== '' && $to !== '') {
            $period = $from . ' to ' . $to;
        } elseif ($from !== '') {
            $period = 'from ' . $from;
        } elseif ($to !== '') {
            $period = 'up to ' . $to;
        } else {
            $period = 'All dates';
        }

        $block = 'All blocks';
        $lab = 'All labs';
        $executive = 'All executives';

        if (trim((string) ($f['block_id'] ?? '')) !== '') {
            $name = Database::fetchValue('SELECT name FROM blocks WHERE id = :id', ['id' => (int) $f['block_id']]);
            $block = ($name !== null && (string) $name !== '') ? (string) $name : ('Block #' . (int) $f['block_id']);
        }
        if (trim((string) ($f['lab_id'] ?? '')) !== '') {
            $name = Database::fetchValue('SELECT name FROM labs WHERE id = :id', ['id' => (int) $f['lab_id']]);
            $lab = ($name !== null && (string) $name !== '') ? (string) $name : ('Lab #' . (int) $f['lab_id']);
        }
        if (trim((string) ($f['exec_id'] ?? '')) !== '') {
            $name = Database::fetchValue('SELECT full_name FROM users WHERE id = :id', ['id' => (int) $f['exec_id']]);
            $executive = ($name !== null && (string) $name !== '') ? (string) $name : ('Executive #' . (int) $f['exec_id']);
        }

        $status = trim((string) ($f['status'] ?? ''));
        $status = $status !== '' ? ucwords(str_replace('_', ' ', $status)) : 'Any status';
        $result = trim((string) ($f['result'] ?? ''));
        $result = $result !== '' ? ucfirst(str_replace('_', ' ', $result)) : 'Any result';

        return 'Period: ' . $period . ' | Block: ' . $block . ' | Lab: ' . $lab
            . ' | Executive: ' . $executive . ' | Status: ' . $status . ' | Result: ' . $result;
    }

    /**
     * Compact PDF filter line. Only administrator-enabled fields are rendered;
     * when every field is disabled the filter block is omitted entirely.
     */
    private function pdfFilterSummary(array $f): string
    {
        $parts = [];

        if (PdfSettings::filterEnabled('period')) {
            $parts[] = 'Date range: ' . $this->humanDateRange($f);
        }

        if (PdfSettings::filterEnabled('block') && trim((string) ($f['block_id'] ?? '')) !== '') {
            $parts[] = 'Block: ' . $this->filterName('blocks', 'Block', (int) $f['block_id']);
        }

        if (PdfSettings::filterEnabled('lab') && trim((string) ($f['lab_id'] ?? '')) !== '') {
            $parts[] = 'Lab: ' . $this->filterName('labs', 'Lab', (int) $f['lab_id']);
        }

        if (PdfSettings::filterEnabled('executive') && trim((string) ($f['exec_id'] ?? '')) !== '') {
            $parts[] = 'Executive: ' . $this->filterName('users', 'Executive', (int) $f['exec_id']);
        }

        if (PdfSettings::filterEnabled('status') && trim((string) ($f['status'] ?? '')) !== '') {
            $parts[] = 'Status: ' . ucwords(str_replace('_', ' ', (string) $f['status']));
        }

        if (PdfSettings::filterEnabled('result') && trim((string) ($f['result'] ?? '')) !== '') {
            $parts[] = 'Result: ' . ucfirst(str_replace('_', ' ', (string) $f['result']));
        }

        return implode(' | ', $parts);
    }

    /**
     * Date-only filters are calendar dates, so they are formatted without
     * applying a timezone conversion.
     */
    private function humanDateRange(array $f): string
    {
        $format = static function (string $value): string {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

            return $date === false ? $value : $date->format('M j, Y');
        };

        $from = trim((string) ($f['from'] ?? ''));
        $to = trim((string) ($f['to'] ?? ''));

        if ($from !== '' && $to !== '') {
            return $format($from) . ' to ' . $format($to);
        }

        if ($from !== '') {
            return 'from ' . $format($from);
        }

        if ($to !== '') {
            return 'up to ' . $format($to);
        }

        return 'All dates';
    }

    private function filterName(string $table, string $label, int $id): string
    {
        $allowed = ['blocks' => 'name', 'labs' => 'name', 'users' => 'full_name'];
        $column = $allowed[$table] ?? '';

        if ($column === '' || $id <= 0) {
            return $label . ' #' . $id;
        }

        try {
            $name = Database::fetchValue("SELECT $column FROM $table WHERE id = :id", ['id' => $id]);
        } catch (\Throwable $e) {
            $name = null;
        }

        return ($name !== null && (string) $name !== '') ? (string) $name : ($label . ' #' . $id);
    }

    /**
     * Generated timestamp in the university timezone (no UTC suffix).
     */
    private function generatedAt(): string
    {
        return format_datetime(gmdate('Y-m-d H:i:s'), 'M j, Y H:i');
    }

    /**
     * Centred brand header for the PDF: the dedicated monogram plus settings names.
     */
    private function pdfBranding(): string
    {
        $parts = [];
        $monogram = PdfSettings::monogramFile();

        if ($monogram !== ''
            && preg_match('/^[A-Za-z0-9._-]{1,120}\.(?:jpg|jpeg|png|webp)$/i', $monogram)
        ) {
            $path = STORAGE_PATH . '/uploads/branding/' . $monogram;
            if (is_file($path)) {
                $mime = match (strtolower((string) pathinfo($monogram, PATHINFO_EXTENSION))) {
                    'png' => 'image/png',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'webp' => 'image/webp',
                    default => 'image/png',
                };
                // Dompdf ignores object-fit, so set explicit proportional
                // dimensions to avoid stretching the uploaded artwork.
                $dimensions = PdfSettings::monogramDimensions($monogram);
                $parts[] = '<img src="data:' . $mime . ';base64,'
                    . base64_encode((string) file_get_contents($path))
                    . '" alt="" width="' . $dimensions['width'] . '" height="' . $dimensions['height']
                    . '" style="width:' . $dimensions['width'] . 'pt;height:' . $dimensions['height']
                    . 'pt;margin-bottom:3px">';
            }
        }

        if (SettingService::bool('general.show_university_name', true)) {
            $university = trim(SettingService::universityName());
            if ($university !== '') {
                $parts[] = '<div class="university">' . e($university) . '</div>';
            }
        }
        if (SettingService::bool('general.show_system_name', true)) {
            $systemName = trim(SettingService::systemName());
            if ($systemName !== '') {
                $parts[] = '<div class="system">' . e($systemName) . '</div>';
            }
        }

        return '<div class="brand" style="text-align:center;margin-bottom:8px">' . implode('', $parts) . '</div>';
    }

    private function inspectionWhere(array $f, string $alias = 'i', bool $dateRange = true): array
    {
        // Only the effective submission counts; a superseded failure must not
        // appear as a second result after its passing reinspection.
        $where = [InspectionRepository::currentClause($alias)];
        $params = [];
        if ($dateRange) {
            $where[] = $alias . '.inspection_date BETWEEN :from AND :to';
            $params['from'] = $f['from'];
            $params['to'] = $f['to'];
        }
        if (($f['block_id'] ?? '') !== '') { $where[] = $alias . '.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
        if (($f['lab_id'] ?? '') !== '') { $where[] = $alias . '.lab_id = :lab_id'; $params['lab_id'] = (int) $f['lab_id']; }
        if (($f['exec_id'] ?? '') !== '') { $where[] = $alias . '.inspector_id = :exec_id'; $params['exec_id'] = (int) $f['exec_id']; }
        if (($f['result'] ?? '') !== '') { $where[] = $alias . '.result = :result'; $params['result'] = $f['result']; }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Resolve the current page and offset for a report list.
     *
     * @return array{0:int,1:int}
     */
    private function pageState(string $key = 'page', int $perPage = 25): array
    {
        $page = max(1, (int) $this->query($key, 1));

        return [$page, ($page - 1) * $perPage];
    }

    /**
     * Run a count query and a limited rows query with identical filters.
     *
     * @param array<string,mixed> $countParams
     * @param array<string,mixed> $rowParams
     * @return array{0:array<int,array<string,mixed>>,1:Paginator}
     */
    private function paginateReportQuery(string $countSql, array $countParams, string $rowsSql, array $rowParams, int $perPage = 25, string $key = 'page'): array
    {
        [$page, $offset] = $this->pageState($key, $perPage);
        $total = (int) Database::fetchValue($countSql, $countParams);
        $rowParams['limit'] = $perPage;
        $rowParams['offset'] = $offset;
        $items = Database::fetchAll($rowsSql . ' LIMIT :limit OFFSET :offset', $rowParams);

        return [$items, new Paginator($items, $total, $perPage, $page)];
    }

    /**
     * Count query for each report detail table. It must mirror the corresponding
     * rows query in weekly()/damage()/... so page totals stay accurate.
     *
     * @param array<string,string> $f
     * @return array{0:string,1:array<string,mixed>}
     */
    private function reportCountQuery(string $type, array $f): array
    {
        switch ($type) {
            case 'damage':
                [$scopeClause, $scopeParams] = $this->scope->damageScope((int) $this->userId(), 'd');
                $where = ['DATE(d.reported_at) BETWEEN :from AND :to', $scopeClause];
                $params = array_merge(['from' => $f['from'], 'to' => $f['to']], $scopeParams);
                if (($f['block_id'] ?? '') !== '') { $where[] = 'd.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
                if (($f['lab_id'] ?? '') !== '') { $where[] = 'd.lab_id = :lab_id'; $params['lab_id'] = (int) $f['lab_id']; }
                if (($f['status'] ?? '') !== '') { $where[] = 'd.status = :status'; $params['status'] = $f['status']; }
                return ['SELECT COUNT(*) FROM damage_reports d WHERE ' . implode(' AND ', $where), $params];

            case 'block':
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                return [
                    "SELECT COUNT(*) FROM (
                        SELECT b.id FROM blocks b
                        LEFT JOIN inspections i ON i.block_id = b.id AND $clause
                        GROUP BY b.id
                    ) report_rows",
                    $params,
                ];

            case 'lab_history':
            case 'weekly':
            default:
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                return ['SELECT COUNT(*) FROM inspections i WHERE ' . $clause, $params];

            case 'compliance':
                \App\Services\SchedulingService::refreshRequirementStatuses();
                [$scopeClause, $scopeParams] = $this->scope->assignmentScope((int) $this->userId(), 'r');
                $where = ['1=1', 'p.superseded_at IS NULL', $scopeClause];
                $params = $scopeParams;
                if (($f['from'] ?? '') !== '') { $where[] = 'DATE(p.due_at) >= :from'; $params['from'] = $f['from']; }
                if (($f['to'] ?? '') !== '') { $where[] = 'DATE(p.due_at) <= :to'; $params['to'] = $f['to']; }
                if (($f['block_id'] ?? '') !== '') { $where[] = 'r.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
                $clause = implode(' AND ', $where);
                return [
                    "SELECT COUNT(*) FROM (
                        SELECT u.id FROM inspection_requirements r
                        JOIN inspection_periods p ON p.id = r.period_id
                        JOIN users u ON u.id = r.assigned_exec_id
                        WHERE $clause AND r.assigned_exec_id IS NOT NULL
                        GROUP BY u.id
                    ) report_rows",
                    $params,
                ];

            case 'outstanding':
                \App\Services\SchedulingService::refreshRequirementStatuses();
                [$scopeClause, $scopeParams] = $this->scope->assignmentScope((int) $this->userId(), 'r');
                $where = ["r.status IN ('pending','overdue','missed','reinspection_required')", 'p.superseded_at IS NULL', $scopeClause];
                $params = $scopeParams;
                if (($f['status'] ?? '') !== '') { $where[0] = 'r.status = :status'; $params['status'] = $f['status']; }
                if (($f['block_id'] ?? '') !== '') { $where[] = 'r.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
                if (($f['lab_id'] ?? '') !== '') { $where[] = 'r.lab_id = :lab_id'; $params['lab_id'] = (int) $f['lab_id']; }
                if (($f['exec_id'] ?? '') !== '') { $where[] = 'r.assigned_exec_id = :exec_id'; $params['exec_id'] = (int) $f['exec_id']; }
                return ['SELECT COUNT(*) FROM inspection_requirements r JOIN inspection_periods p ON p.id = r.period_id WHERE ' . implode(' AND ', $where), $params];

            case 'failures':
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                return [
                    "SELECT COUNT(*) FROM (
                        SELECT a.item_code_snapshot, a.item_prompt_snapshot, a.group_snapshot
                        FROM inspection_answers a
                        JOIN inspections i ON i.id = a.inspection_id
                        WHERE $clause AND a.is_failed = 1
                        GROUP BY a.item_code_snapshot, a.item_prompt_snapshot, a.group_snapshot
                    ) report_rows",
                    $params,
                ];

            case 'quick_assets':
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                return [
                    'SELECT COUNT(*) FROM quick_inspection_assets qa
                     JOIN inspections i ON i.id = qa.inspection_id
                     JOIN labs l ON l.id = i.lab_id
                     JOIN blocks b ON b.id = i.block_id
                     JOIN users u ON u.id = i.inspector_id
                     WHERE ' . $clause . " AND i.mode = 'quick' AND (qa.status = 'faulty' OR qa.powered_on = 0)",
                    $params,
                ];
        }
    }

    private function logGeneration(string $type, string $format, array $filters, int $rowCount): int
    {
        try {
            $user = $this->user();
            $title = $this->reportTitle($type);
            $id = Database::insert(
                'INSERT INTO report_generations (report_type, title, filters, filters_hash, format, row_count, summary, generated_by, generated_by_name, generated_at)
                 VALUES (:report_type, :title, :filters, :filters_hash, :format, :row_count, :summary, :generated_by, :generated_by_name, NOW(6))',
                [
                    'report_type'      => $type,
                    'title'            => $title,
                    'filters'          => json_encode($filters),
                    'filters_hash'     => hash('sha256', (string) json_encode($filters)),
                    'format'           => $format,
                    'row_count'        => $rowCount,
                    // report_generations.summary has a json_valid check constraint.
                    'summary'          => json_encode(['filters' => $this->filterSummary($filters)]),
                    'generated_by'     => $user ? (int) $user['id'] : null,
                    'generated_by_name' => $user['full_name'] ?? null,
                ]
            );

            AuditService::log(
                'reports.generation.created',
                'report_generation',
                (string) $id,
                'Generated ' . $format . ' report: ' . $title,
                ['report_type' => $type, 'format' => $format, 'row_count' => $rowCount],
                'info'
            );

            return $id;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function reportTitle(string $type): string
    {
        return match ($type) {
            'weekly' => 'Weekly Inspection Summary',
            'damage' => 'Damage and Maintenance Report',
            'block' => 'Block-wise Inspection Report',
            'lab_history' => 'Lab Inspection History Report',
            'compliance' => 'Executive Compliance Report',
            'outstanding' => 'Outstanding / Overdue / Missed Inspections',
            'failures' => 'Checklist Item Failure Analysis',
            'quick_assets' => 'Quick Inspection Fault Report',
            default => 'Inspection Report',
        };
    }

    public function weekly()
    {
        $f = $this->filters('weekly');
        [$clause, $params] = $this->inspectionWhere($f, 'i', true);
        $failed = (int) Database::fetchValue("SELECT COUNT(*) FROM inspections i WHERE $clause AND i.result = 'fail'", $params);
        [$damageScope, $damageScopeParams] = $this->scope->damageScope((int) $this->userId(), 'd');
        $damage = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM damage_reports d WHERE DATE(d.reported_at) BETWEEN :from AND :to AND $damageScope",
            array_merge(['from' => $f['from'], 'to' => $f['to']], $damageScopeParams)
        );
        [$countSql, $countParams] = $this->reportCountQuery('weekly', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT i.reference_number, i.inspection_date, i.result, i.failed_count, l.code AS lab_code, b.code AS block_code,
                    u.full_name AS inspector, " . InspectionRepository::overdueFlagClause() . " AS overdue_flag
             FROM inspections i JOIN labs l ON l.id=i.lab_id JOIN blocks b ON b.id=i.block_id JOIN users u ON u.id=i.inspector_id
             LEFT JOIN inspection_periods p ON p.id=i.period_id
             WHERE $clause ORDER BY i.inspection_date DESC, i.submitted_at DESC",
            $params
        );

        return $this->view('reports/weekly', [
            'title' => $this->reportTitle('weekly'), 'from' => $f['from'], 'to' => $f['to'],
            'total' => $paginator->total(), 'failed' => $failed, 'damage' => $damage, 'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('weekly', $f),
        ]);
    }

    public function damage()
    {
        $f = $this->filters('damage');
        [$scopeClause, $scopeParams] = $this->scope->damageScope((int) $this->userId(), 'd');
        $where = ['DATE(d.reported_at) BETWEEN :from AND :to', $scopeClause];
        $params = array_merge(['from' => $f['from'], 'to' => $f['to']], $scopeParams);
        if ($f['block_id'] !== '') { $where[] = 'd.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
        if ($f['lab_id'] !== '') { $where[] = 'd.lab_id = :lab_id'; $params['lab_id'] = (int) $f['lab_id']; }
        if ($f['status'] !== '') { $where[] = 'd.status = :status'; $params['status'] = $f['status']; }
        $clause = implode(' AND ', $where);
        [$countSql, $countParams] = $this->reportCountQuery('damage', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT d.reference_number, d.title, d.severity, d.status, d.reported_at, l.code AS lab_code, b.code AS block_code, u.full_name AS reporter
             FROM damage_reports d JOIN labs l ON l.id=d.lab_id JOIN blocks b ON b.id=d.block_id JOIN users u ON u.id=d.reported_by
             WHERE $clause ORDER BY d.reported_at DESC",
            $params
        );

        return $this->view('reports/damage', [
            'title' => $this->reportTitle('damage'), 'from' => $f['from'], 'to' => $f['to'], 'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('damage', $f),
        ]);
    }

    public function blockReport()
    {
        $f = $this->filters('block');
        [$clause, $params] = $this->inspectionWhere($f, 'i', true);
        [$countSql, $countParams] = $this->reportCountQuery('block', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT b.id, b.code AS block_code, b.name AS block_name,
                    COUNT(i.id) AS total_inspections,
                    SUM(CASE WHEN i.result='fail' THEN 1 ELSE 0 END) AS failed_inspections,
                    SUM(CASE WHEN i.result='pass' THEN 1 ELSE 0 END) AS passed_inspections,
                    SUM(i.failed_count) AS failed_items,
                    SUM(CASE WHEN "
                . InspectionRepository::overdueFlagClause() .
                " = 1 THEN 1 ELSE 0 END) AS late_inspections
             FROM blocks b
             LEFT JOIN inspections i ON i.block_id = b.id AND $clause
             LEFT JOIN inspection_periods p ON p.id = i.period_id
             GROUP BY b.id, b.code, b.name
             ORDER BY b.code ASC",
            $params
        );
        return $this->view('reports/block', [
            'title' => $this->reportTitle('block'), 'from' => $f['from'], 'to' => $f['to'], 'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('block', $f),
        ]);
    }

    public function labHistory()
    {
        $f = $this->filters('lab_history');
        [$clause, $params] = $this->inspectionWhere($f, 'i', true);
        [$countSql, $countParams] = $this->reportCountQuery('lab_history', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT i.reference_number, i.inspection_date, i.submitted_at, i.result, i.failed_count, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, u.full_name AS inspector,
                    " . InspectionRepository::overdueFlagClause() . " AS overdue_flag
             FROM inspections i JOIN labs l ON l.id=i.lab_id JOIN blocks b ON b.id=i.block_id JOIN users u ON u.id=i.inspector_id
             LEFT JOIN inspection_periods p ON p.id=i.period_id
              WHERE $clause ORDER BY b.code ASC, l.code ASC, i.inspection_date DESC",
            $params
        );
        return $this->view('reports/lab_history', [
            'title' => $this->reportTitle('lab_history'), 'from' => $f['from'], 'to' => $f['to'], 'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('lab_history', $f),
        ]);
    }

    public function compliance()
    {
        $f = $this->filters('compliance');
        \App\Services\SchedulingService::refreshRequirementStatuses();
        [$scopeClause, $scopeParams] = $this->scope->assignmentScope((int) $this->userId(), 'r');
        $where = ['1=1', 'p.superseded_at IS NULL', $scopeClause]; $params = $scopeParams;
        if ($f['from'] !== '') { $where[] = 'DATE(p.due_at) >= :from'; $params['from'] = $f['from']; }
        if ($f['to'] !== '') { $where[] = 'DATE(p.due_at) <= :to'; $params['to'] = $f['to']; }
        if ($f['block_id'] !== '') { $where[] = 'r.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
        $clause = implode(' AND ', $where);
        [$countSql, $countParams] = $this->reportCountQuery('compliance', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT u.id, u.full_name,
                    COUNT(r.id) AS assigned_total,
                    SUM(CASE WHEN r.status='submitted' THEN 1 ELSE 0 END) AS submitted_count,
                    SUM(CASE WHEN r.status='overdue' THEN 1 ELSE 0 END) AS overdue_count,
                    SUM(CASE WHEN r.status='missed' THEN 1 ELSE 0 END) AS missed_count,
                    SUM(CASE WHEN r.status IN ('pending','reinspection_required') THEN 1 ELSE 0 END) AS pending_count
             FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             JOIN users u ON u.id = r.assigned_exec_id
             WHERE $clause AND r.assigned_exec_id IS NOT NULL
             GROUP BY u.id, u.full_name
             ORDER BY missed_count DESC, overdue_count DESC, submitted_count DESC",
            $params
        );
        return $this->view('reports/compliance', [
            'title' => $this->reportTitle('compliance'), 'from' => $f['from'], 'to' => $f['to'], 'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('compliance', $f),
        ]);
    }

    /**
     * Dashboard shortcut: open the outstanding register narrowed to overdue
     * requirements only. Filters stay in this user's session and never enter
     * the URL, matching the rest of the report centre.
     */
    public function overdueOutstanding()
    {
        return $this->outstandingStatusPreset('overdue');
    }

    /**
     * Dashboard shortcut for the closed-slot/missed counter.
     */
    public function missedOutstanding()
    {
        return $this->outstandingStatusPreset('missed');
    }

    /**
     * @return \App\Support\Response
     */
    private function outstandingStatusPreset(string $status)
    {
        if (!in_array($status, ['overdue', 'missed'], true)) {
            throw new HttpException(404, 'Unknown outstanding status preset.');
        }
        if (!$this->can('reports.generate')) {
            throw new HttpException(403, 'You do not have permission to generate reports.');
        }

        $filters = $this->filters('outstanding');
        $filters['block_id'] = '';
        $filters['lab_id'] = '';
        $filters['exec_id'] = '';
        $filters['status'] = $status;
        $filters['result'] = '';
        $filters = $this->scope->apply($filters, (int) $this->userId());

        Session::put($this->filterSessionKey('outstanding'), $filters);

        return $this->redirectTo(route('reports.outstanding'));
    }

    public function outstanding()
    {
        $f = $this->filters('outstanding');
        \App\Services\SchedulingService::refreshRequirementStatuses();
        [$scopeClause, $scopeParams] = $this->scope->assignmentScope((int) $this->userId(), 'r');
        $where = ["r.status IN ('pending','overdue','missed','reinspection_required')", 'p.superseded_at IS NULL', $scopeClause];
        $params = $scopeParams;

        if ($f['status'] !== '') {
            $where[0] = 'r.status = :status';
            $params['status'] = $f['status'];
        }
        if ($f['block_id'] !== '') { $where[] = 'r.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
        if ($f['lab_id'] !== '') { $where[] = 'r.lab_id = :lab_id'; $params['lab_id'] = (int) $f['lab_id']; }
        if ($f['exec_id'] !== '') { $where[] = 'r.assigned_exec_id = :exec_id'; $params['exec_id'] = (int) $f['exec_id']; }

        $clause = implode(' AND ', $where);
        [$countSql, $countParams] = $this->reportCountQuery('outstanding', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT r.id, r.status, r.due_at, p.period_label, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, u.full_name AS exec_name
             FROM inspection_requirements r JOIN inspection_periods p ON p.id=r.period_id JOIN labs l ON l.id=r.lab_id JOIN blocks b ON b.id=r.block_id LEFT JOIN users u ON u.id=r.assigned_exec_id
             WHERE $clause ORDER BY FIELD(r.status,'overdue','missed','reinspection_required','pending'), p.due_at ASC",
            $params
        );
        $title = $this->reportTitle('outstanding');
        if ($f['status'] === 'overdue') {
            $title = 'Overdue requirements';
        } elseif ($f['status'] === 'missed') {
            $title = 'Missed requirements';
        }

        return $this->view('reports/outstanding', [
            'title' => $title, 'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('outstanding', $f),
        ]);
    }

    public function failures()
    {
        $f = $this->filters('failures');
        [$clause, $params] = $this->inspectionWhere($f, 'i', true);
        [$countSql, $countParams] = $this->reportCountQuery('failures', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT a.item_code_snapshot, a.item_prompt_snapshot, a.group_snapshot,
                    COUNT(*) AS fail_count,
                    COUNT(DISTINCT a.inspection_id) AS inspection_count
             FROM inspection_answers a
             JOIN inspections i ON i.id = a.inspection_id
             WHERE $clause AND a.is_failed = 1
             GROUP BY a.item_code_snapshot, a.item_prompt_snapshot, a.group_snapshot
             ORDER BY fail_count DESC, a.item_code_snapshot ASC",
            $params
        );
        return $this->view('reports/failures', [
            'title' => $this->reportTitle('failures'), 'from' => $f['from'], 'to' => $f['to'], 'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('failures', $f),
        ]);
    }

    public function quickAssets()
    {
        $f = $this->filters('quick_assets');
        [$clause, $params] = $this->inspectionWhere($f, 'i', true);
        [$countSql, $countParams] = $this->reportCountQuery('quick_assets', $f);
        [$items, $paginator] = $this->paginateReportQuery(
            $countSql,
            $countParams,
            "SELECT i.reference_number, i.inspection_date, i.submitted_at, b.code AS block_code,
                    l.code AS lab_code, qa.asset_type, qa.asset_no, qa.status, qa.powered_on, qa.note,
                    u.full_name AS inspector
             FROM quick_inspection_assets qa
             JOIN inspections i ON i.id = qa.inspection_id
             JOIN labs l ON l.id = i.lab_id
             JOIN blocks b ON b.id = i.block_id
             JOIN users u ON u.id = i.inspector_id
             WHERE $clause AND i.mode = 'quick' AND (qa.status = 'faulty' OR qa.powered_on = 0)
             ORDER BY i.inspection_date DESC, i.submitted_at DESC, qa.asset_type ASC, qa.asset_no ASC",
            $params
        );

        return $this->view('reports/quick_assets', [
            'title' => $this->reportTitle('quick_assets'), 'from' => $f['from'], 'to' => $f['to'],
            'items' => $items, 'filters' => $f,
            'paginator' => $paginator,
            'shareViewQuery' => $this->shareViewQuery('quick_assets', $f),
        ]);
    }

    /**
     * Rows + headers for exports and shared reports. Pass a limit/offset only
     * for on-screen pagination; exports stay intentionally unbounded.
     *
     * @return array{0:array<int,string>,1:array<int,array<int,mixed>>,2:int}
     */
    private function dataset(string $type, array $f, ?int $limit = null, int $offset = 0): array
    {
        $limitSql = $limit === null ? '' : ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        $total = null;
        if ($limit !== null) {
            [$countSql, $countParams] = $this->reportCountQuery($type, $f);
            $total = (int) Database::fetchValue($countSql, $countParams);
        }

        switch ($type) {
            case 'damage':
                [$scopeClause, $scopeParams] = $this->scope->damageScope((int) $this->userId(), 'd');
                $where = ['DATE(d.reported_at) BETWEEN :from AND :to', $scopeClause];
                $params = array_merge(['from' => $f['from'], 'to' => $f['to']], $scopeParams);
                if (($f['block_id'] ?? '') !== '') { $where[] = 'd.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
                if (($f['lab_id'] ?? '') !== '') { $where[] = 'd.lab_id = :lab_id'; $params['lab_id'] = (int) $f['lab_id']; }
                if (($f['status'] ?? '') !== '') { $where[] = 'd.status = :status'; $params['status'] = $f['status']; }
                $clause = implode(' AND ', $where);
                $rows = Database::fetchAll(
                    "SELECT d.reference_number, b.code block_code, l.code lab_code, d.title, d.severity, d.status, d.reported_at, u.full_name reporter
                     FROM damage_reports d
                     JOIN labs l ON l.id = d.lab_id
                     JOIN blocks b ON b.id = d.block_id
                     JOIN users u ON u.id = d.reported_by
                     WHERE $clause ORDER BY d.reported_at DESC" . $limitSql,
                    $params
                );

                return [
                    ['Reference', 'Block', 'Lab', 'Title', 'Severity', 'Status', 'Reported At', 'Reporter'],
                    array_map(
                        fn ($r) => [$r['reference_number'], $r['block_code'], $r['lab_code'], $r['title'], $r['severity'], $r['status'], $r['reported_at'], $r['reporter']],
                        $rows
                    ),
                    $total ?? count($rows),
                ];

            case 'block':
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                $rows = Database::fetchAll(
                    "SELECT b.code block_code, b.name block_name,
                            COUNT(i.id) total_inspections,
                            SUM(CASE WHEN i.result='fail' THEN 1 ELSE 0 END) failed_inspections,
                            SUM(CASE WHEN i.result='pass' THEN 1 ELSE 0 END) passed_inspections,
                            SUM(i.failed_count) failed_items,
                            SUM(CASE WHEN "
                        . InspectionRepository::overdueFlagClause() .
                        " = 1 THEN 1 ELSE 0 END) late_inspections
                     FROM blocks b
                     LEFT JOIN inspections i ON i.block_id = b.id AND $clause
                     LEFT JOIN inspection_periods p ON p.id = i.period_id
                     GROUP BY b.id, b.code, b.name
                     ORDER BY b.code ASC" . $limitSql,
                    $params
                );

                return [
                    ['Block Code', 'Block', 'Total Inspections', 'Passed', 'Failed', 'Failed Items', 'Late'],
                    array_map(
                        fn ($r) => [$r['block_code'], $r['block_name'], $r['total_inspections'], $r['passed_inspections'], $r['failed_inspections'], $r['failed_items'], $r['late_inspections']],
                        $rows
                    ),
                    $total ?? count($rows),
                ];

            case 'lab_history':
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                $rows = Database::fetchAll(
                    "SELECT i.reference_number, i.inspection_date, b.code block_code, l.code lab_code,
                            l.name lab_name, u.full_name inspector, i.result, i.failed_count,
                            " . InspectionRepository::overdueFlagClause() . " AS overdue_flag
                     FROM inspections i
                     JOIN labs l ON l.id = i.lab_id
                     JOIN blocks b ON b.id = i.block_id
                     JOIN users u ON u.id = i.inspector_id
                     LEFT JOIN inspection_periods p ON p.id = i.period_id
                     WHERE $clause ORDER BY b.code ASC, l.code ASC, i.inspection_date DESC" . $limitSql,
                    $params
                );

                return [
                    ['Reference', 'Date', 'Block', 'Lab Code', 'Lab', 'Inspector', 'Result', 'Failed Count', 'Submitted Late'],
                    array_map(
                        fn ($r) => [$r['reference_number'], $r['inspection_date'], $r['block_code'], $r['lab_code'], $r['lab_name'], $r['inspector'], $r['result'], $r['failed_count'], (int) $r['overdue_flag'] === 1 ? 'Yes' : 'No'],
                        $rows
                    ),
                    $total ?? count($rows),
                ];

            case 'compliance':
                \App\Services\SchedulingService::refreshRequirementStatuses();
                [$scopeClause, $scopeParams] = $this->scope->assignmentScope((int) $this->userId(), 'r');
                $where = ['1=1', 'p.superseded_at IS NULL', $scopeClause];
                $params = $scopeParams;
                if (($f['from'] ?? '') !== '') { $where[] = 'DATE(p.due_at) >= :from'; $params['from'] = $f['from']; }
                if (($f['to'] ?? '') !== '') { $where[] = 'DATE(p.due_at) <= :to'; $params['to'] = $f['to']; }
                if (($f['block_id'] ?? '') !== '') { $where[] = 'r.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
                $clause = implode(' AND ', $where);
                $rows = Database::fetchAll(
                    "SELECT u.full_name,
                            COUNT(r.id) assigned_total,
                            SUM(CASE WHEN r.status='submitted' THEN 1 ELSE 0 END) submitted_count,
                            SUM(CASE WHEN r.status='overdue' THEN 1 ELSE 0 END) overdue_count,
                            SUM(CASE WHEN r.status='missed' THEN 1 ELSE 0 END) missed_count,
                            SUM(CASE WHEN r.status IN ('pending','reinspection_required') THEN 1 ELSE 0 END) pending_count
                     FROM inspection_requirements r
                     JOIN inspection_periods p ON p.id = r.period_id
                     JOIN users u ON u.id = r.assigned_exec_id
                     WHERE $clause AND r.assigned_exec_id IS NOT NULL
                     GROUP BY u.id, u.full_name
                     ORDER BY missed_count DESC, overdue_count DESC, submitted_count DESC" . $limitSql,
                    $params
                );

                return [
                    ['Executive', 'Assigned', 'Submitted', 'Pending', 'Overdue', 'Missed'],
                    array_map(
                        fn ($r) => [$r['full_name'], $r['assigned_total'], $r['submitted_count'], $r['pending_count'], $r['overdue_count'], $r['missed_count']],
                        $rows
                    ),
                    $total ?? count($rows),
                ];

            case 'outstanding':
                \App\Services\SchedulingService::refreshRequirementStatuses();
                [$scopeClause, $scopeParams] = $this->scope->assignmentScope((int) $this->userId(), 'r');
                $where = ["r.status IN ('pending','overdue','missed','reinspection_required')", 'p.superseded_at IS NULL', $scopeClause];
                $params = $scopeParams;
                if (($f['block_id'] ?? '') !== '') { $where[] = 'r.block_id = :block_id'; $params['block_id'] = (int) $f['block_id']; }
                if (($f['lab_id'] ?? '') !== '') { $where[] = 'r.lab_id = :lab_id'; $params['lab_id'] = (int) $f['lab_id']; }
                if (($f['exec_id'] ?? '') !== '') { $where[] = 'r.assigned_exec_id = :exec_id'; $params['exec_id'] = (int) $f['exec_id']; }
                if (($f['status'] ?? '') !== '') { $where[0] = 'r.status = :status'; $params['status'] = $f['status']; }
                $clause = implode(' AND ', $where);
                $rows = Database::fetchAll(
                    "SELECT p.period_label, b.code block_code, l.code lab_code, u.full_name exec_name, r.due_at, r.status
                     FROM inspection_requirements r
                     JOIN inspection_periods p ON p.id = r.period_id
                     JOIN labs l ON l.id = r.lab_id
                     JOIN blocks b ON b.id = r.block_id
                     LEFT JOIN users u ON u.id = r.assigned_exec_id
                     WHERE $clause
                     ORDER BY FIELD(r.status, 'overdue', 'missed', 'reinspection_required', 'pending'), p.due_at ASC" . $limitSql,
                    $params
                );

                return [
                    ['Period', 'Block', 'Lab', 'Assigned Exec', 'Due', 'Status'],
                    array_map(
                        fn ($r) => [$r['period_label'], $r['block_code'], $r['lab_code'], $r['exec_name'] ?? 'Unassigned', format_datetime($r['due_at'] ?? null, 'Y-m-d H:i'), $r['status']],
                        $rows
                    ),
                    $total ?? count($rows),
                ];

            case 'failures':
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                $rows = Database::fetchAll(
                    "SELECT a.item_code_snapshot, a.group_snapshot, a.item_prompt_snapshot,
                            COUNT(*) fail_count, COUNT(DISTINCT a.inspection_id) inspection_count
                     FROM inspection_answers a
                     JOIN inspections i ON i.id = a.inspection_id
                     WHERE $clause AND a.is_failed = 1
                     GROUP BY a.item_code_snapshot, a.item_prompt_snapshot, a.group_snapshot
                     ORDER BY fail_count DESC, a.item_code_snapshot ASC" . $limitSql,
                    $params
                );

                return [
                    ['Item Code', 'Group', 'Item', 'Fail Count', 'Inspections Affected'],
                    array_map(
                        fn ($r) => [$r['item_code_snapshot'], $r['group_snapshot'] ?? '', $r['item_prompt_snapshot'], $r['fail_count'], $r['inspection_count']],
                        $rows
                    ),
                    $total ?? count($rows),
                ];

            case 'quick_assets':
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                $rows = Database::fetchAll(
                    "SELECT i.reference_number, i.inspection_date, b.code block_code, l.code lab_code,
                            qa.asset_type, qa.asset_no, qa.status, qa.powered_on, qa.note, u.full_name inspector
                     FROM quick_inspection_assets qa
                     JOIN inspections i ON i.id = qa.inspection_id
                     JOIN labs l ON l.id = i.lab_id
                     JOIN blocks b ON b.id = i.block_id
                     JOIN users u ON u.id = i.inspector_id
                     WHERE $clause AND i.mode = 'quick' AND (qa.status = 'faulty' OR qa.powered_on = 0)
                     ORDER BY i.inspection_date DESC, i.submitted_at DESC, qa.asset_type ASC, qa.asset_no ASC" . $limitSql,
                    $params
                );

                return [
                    ['Reference', 'Date', 'Block', 'Lab', 'Asset', 'Status', 'Powered On', 'Note', 'Inspector'],
                    array_map(
                        fn ($r) => [$r['reference_number'], $r['inspection_date'], $r['block_code'], $r['lab_code'], ($r['asset_type'] === 'pc' ? 'PC ' : 'Multimedia ') . $r['asset_no'], $r['status'], $r['asset_type'] === 'pc' ? ($r['powered_on'] == 1 ? 'yes' : 'no') : '', $r['note'] ?? '', $r['inspector']],
                        $rows
                    ),
                    $total ?? count($rows),
                ];

            case 'weekly':
            default:
                [$clause, $params] = $this->inspectionWhere($f, 'i', true);
                $rows = Database::fetchAll(
                    "SELECT i.reference_number, i.inspection_date, b.code block_code, l.code lab_code,
                            u.full_name inspector, i.result, i.failed_count,
                            " . InspectionRepository::overdueFlagClause() . " AS overdue_flag
                     FROM inspections i
                     JOIN labs l ON l.id = i.lab_id
                     JOIN blocks b ON b.id = i.block_id
                     JOIN users u ON u.id = i.inspector_id
                     LEFT JOIN inspection_periods p ON p.id = i.period_id
                     WHERE $clause ORDER BY i.inspection_date DESC, i.submitted_at DESC" . $limitSql,
                    $params
                );

                return [
                    ['Reference', 'Date', 'Block', 'Lab', 'Inspector', 'Result', 'Failed Count', 'Submitted Late'],
                    array_map(
                        fn ($r) => [$r['reference_number'], $r['inspection_date'], $r['block_code'], $r['lab_code'], $r['inspector'], $r['result'], $r['failed_count'], (int) $r['overdue_flag'] === 1 ? 'Yes' : 'No'],
                        $rows
                    ),
                    $total ?? count($rows),
                ];
        }
    }

    /**
     * Resolve the report type and filters for an export. Ordinary exports use
     * the current user's saved filters; a share id loads that share's frozen
     * snapshot without accepting dates from the URL.
     *
     * @return array{0:string,1:array<string,string>}
     */
    private function exportContext(): array
    {
        $type = (string) ($_GET['type'] ?? 'weekly');
        if (!in_array($type, self::REPORT_TYPES, true)) {
            $type = 'weekly';
        }

        $shareId = (int) ($_GET['share_id'] ?? 0);
        if ($shareId > 0) {
            if (!$this->can('reports.view_shared')) {
                throw new HttpException(403, 'You do not have permission to export shared reports.');
            }
            $share = $this->accessibleShare($shareId);
            $sharedType = (string) ($share['report_type'] ?? $type);
            $type = in_array($sharedType, self::REPORT_TYPES, true) ? $sharedType : $type;

            return [$type, $this->shareFilters($share)];
        }

        return [$type, $this->filters($type)];
    }

    public function exportCsv()
    {
        [$type, $f] = $this->exportContext();
        [$headers, $rows] = $this->dataset($type, $f);
        $this->logGeneration($type, 'csv', $f, count($rows));

        $out = fopen('php://temp', 'w+');
        fwrite($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, ['Report', $this->reportTitle($type)], ',', '"', '\\');
        fputcsv($out, ['University', SettingService::universityName()], ',', '"', '\\');
        fputcsv($out, ['System', SettingService::systemName()], ',', '"', '\\');
        fputcsv($out, ['Generated', $this->generatedAt()], ',', '"', '\\');
        fputcsv($out, ['Filters', $this->filterSummary($f)], ',', '"', '\\');
        fputcsv($out, [], ',', '"', '\\');
        fputcsv($out, $headers, ',', '"', '\\');
        foreach ($rows as $r) { fputcsv($out, $r, ',', '"', '\\'); }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return \App\Support\Response::text($csv, 200)->withHeaders([
            'Content-Type'        => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="report-' . $type . '-' . gmdate('Ymd-His') . '.csv"',
        ]);
    }

    public function exportPdf()
    {
        [$type, $f] = $this->exportContext();

        return $this->pdfResponse($type, $f);
    }

    /**
     * Render a report as PDF using resolved filters. Shared reports call this
     * with the share's frozen snapshot rather than the caller's saved filters.
     */
    private function pdfResponse(string $type, array $f, ?string $filename = null)
    {
        [$headers, $rows] = $this->dataset($type, $f);

        if (!class_exists('Dompdf\\Dompdf')) {
            Session::flash('error', 'PDF export is not available on this server (Dompdf not installed). You can use CSV export instead.');

            return $this->redirect('reports.index');
        }

        $style = 'body{font-family:Arial,sans-serif;font-size:10px;color:#222}'
            . '.brand{text-align:center;margin-bottom:8px}'
            . '.brand img{display:block;margin:0 auto 4px auto}'
            . '.university{font-size:15px;font-weight:bold;letter-spacing:.3px}'
            . '.system{font-size:11px;color:#444;margin-top:2px}'
            . 'h1{font-size:15px;text-align:center;margin:10px 0 4px}'
            . '.meta{color:#444;font-size:9px;margin:2px 0}'
            . '.filters{border:1px solid #ddd;background:#f7f7f7;padding:4px 6px;margin:6px 0}'
            . 'hr{border:0;border-top:1px solid #999;margin:8px 0}'
            . 'table{width:100%;border-collapse:collapse;margin-top:6px;font-size:9px}'
            . 'thead{display:table-header-group}'
            . 'th,td{border:1px solid #bbb;padding:4px 5px;text-align:left;vertical-align:top}'
            . 'th{background:#eeeeee}';

        $html = '<html><head><meta charset="utf-8"><style>' . $style . '</style></head><body>';
        $html .= $this->pdfBranding();
        $html .= '<h1>' . e($this->reportTitle($type)) . '</h1>';
        $html .= '<div class="meta" style="text-align:center">Generated: ' . e($this->generatedAt()) . '</div>';
        $pdfFilters = $this->pdfFilterSummary($f);
        if ($pdfFilters !== '') {
            $html .= '<div class="filters">' . e($pdfFilters) . '</div>';
        }
        $html .= '<hr>';
        $html .= '<table><thead><tr>';
        foreach ($headers as $h) { $html .= '<th>' . e((string)$h) . '</th>'; }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr>';
            foreach ($r as $c) { $html .= '<td>' . e((string)$c) . '</td>'; }
            $html .= '</tr>';
        }
        if (empty($rows)) { $html .= '<tr><td colspan="' . count($headers) . '">No data</td></tr>'; }
        $html .= '</tbody></table></body></html>';

        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $this->logGeneration($type, 'pdf', $f, count($rows));

        $filename = $filename ?? 'report-' . $type . '-' . gmdate('Ymd-His') . '.pdf';

        return \App\Support\Response::text($dompdf->output(), 200)->withHeaders([
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function share()
    {
        $user = $this->user();
        $uid = $user ? (int) $user['id'] : 0;
        if (!$this->can('reports.share') || !$this->can('reports.generate')) {
            throw new HttpException(403, 'You need report generation and sharing permission to create a share.');
        }

        $reportType = (string) $this->post('report_type', 'weekly');
        if (!in_array($reportType, self::REPORT_TYPES, true)) {
            $reportType = 'weekly';
        }
        // Blank or missing dates are normalised to the same default window as
        // the live report screens. Do not strip them: the dataset queries and
        // stored share snapshot require both keys to be present.
        $filters = $this->scope->apply($this->normalizeFilters([
            'from'     => $this->post('from'),
            'to'       => $this->post('to'),
            'block_id' => $this->post('block_id'),
            'lab_id'   => $this->post('lab_id'),
            'exec_id'  => $this->post('exec_id'),
            'status'   => $this->post('status'),
            'result'   => $this->post('result'),
        ]), $uid);

        $recipients = $this->post('recipients', []);
        if (!is_array($recipients)) {
            $recipients = [];
        }
        // Enforce the same role-based recipient scope as the search endpoint,
        // even if a POST is crafted with arbitrary user ids.
        $allowed = $this->allowedRecipientIds();
        $recipients = array_values(array_intersect($allowed, array_map('intval', $recipients)));

        if ($recipients === []) {
            Session::flash('error', 'Select at least one recipient before creating a share. Without a recipient, nobody except you can open it.');

            return $this->redirectTo(route('reports.index') . '#share');
        }

        // A share may be permanent. Only the explicit "Never" choice (0)
        // clears the expiry; invalid or out-of-range values fall back to the
        // default week rather than accidentally creating a permanent share.
        $expiresInput = strtolower(trim((string) $this->post('expires_hours', '168')));
        $expiresHours = ctype_digit($expiresInput) ? (int) $expiresInput : 168;
        if ($expiresInput === 'never' || $expiresInput === '0') {
            $expiresHours = 0;
        } elseif ($expiresHours <= 0 || $expiresHours > 8760) {
            $expiresHours = 168;
        }
        $expiresAt = $expiresHours === 0
            ? null
            : gmdate('Y-m-d H:i:s', time() + ($expiresHours * 3600));

        // A share is a generated snapshot. Linking it to generation history is
        // what makes "delete the generated report" revoke every recipient.
        [, $rows] = $this->dataset($reportType, $filters);
        $generationId = $this->logGeneration($reportType, 'share', $filters, count($rows));
        if ($generationId <= 0) {
            Session::flash('error', 'The report snapshot could not be recorded. The share was not created.');

            return $this->redirectTo(route('reports.index') . '#share');
        }

        $shareId = $this->shares->create([
            'report_generation_id' => $generationId,
            'report_type' => $reportType,
            'title'       => $this->reportTitle($reportType),
            'filters'     => $filters,
            'shared_by'   => $uid,
            'shared_by_name' => $user['full_name'] ?? null,
            'access_mode' => 'authenticated',
            'expires_at'  => $expiresAt,
            'recipients'  => $recipients,
        ]);

        AuditService::log(
            'reports.share.created',
            'report_share',
            (string) $shareId,
            'Created report share for ' . $this->reportTitle($reportType),
            ['report_generation_id' => $generationId, 'recipients' => $recipients, 'expires_at' => $expiresAt],
            'notice'
        );

        $expiryText = $expiresAt === null
            ? 'no expiry'
            : 'expires ' . format_datetime($expiresAt, 'M j, Y H:i');
        Session::flash('success', 'Report share created (' . $expiryText . ').');

        return $this->redirect('reports.index');
    }

    /**
     * Load a share the signed-in user is allowed to open, including the soft
     * delete check on its source generation.
     *
     * @return array<string,mixed>
     */
    private function accessibleShare(int $id): array
    {
        $share = $this->shares->find($id);
        if ($share === null) {
            throw new HttpException(404, 'Share not found or its source report was deleted.');
        }

        if (!empty($share['revoked_at'])) {
            throw new HttpException(403, 'This share was revoked and can no longer be opened.');
        }
        if (!empty($share['expires_at']) && strtotime((string) $share['expires_at']) <= time()) {
            throw new HttpException(403, 'This share has expired.');
        }

        $user = $this->user();
        $uid = $user ? (int) $user['id'] : null;
        $recipients = $this->shares->recipients($id);
        if (!$this->can('reports.manage_shares') && !$this->shares->canAccess($id, $uid)) {
            $message = $recipients === []
                ? 'This share was created without recipients. Ask the creator to share it with you again.'
                : 'You are not a recipient of this shared report.';
            throw new HttpException(403, $message);
        }

        $generationId = (int) ($share['report_generation_id'] ?? 0);
        if ($generationId > 0 && $this->generations->findActive($generationId) === null) {
            throw new HttpException(404, 'The generated report behind this share was deleted.');
        }

        return $share;
    }

    /**
     * A shared report is a frozen snapshot: URL values must never override it.
     *
     * @param array<string,mixed> $share
     * @return array<string,string>
     */
    private function shareFilters(array $share): array
    {
        $filters = json_decode((string) ($share['generation_filters'] ?? $share['filters'] ?? '{}'), true);

        return $this->normalizeFilters(is_array($filters) ? $filters : []);
    }

    public function shareView()
    {
        if (!$this->can('reports.view_shared')) {
            throw new HttpException(403, 'You do not have permission to view shared reports.');
        }

        $id = (int) $this->param('id');
        $share = $this->accessibleShare($id);
        $f = $this->shareFilters($share);
        $perPage = 25;
        [$page, $offset] = $this->pageState('page', $perPage);
        [$headers, $rows, $total] = $this->dataset((string) $share['report_type'], $f, $perPage, $offset);
        $this->shares->recordView($id);

        return $this->view('reports/shared', [
            'title'       => 'Shared Report: ' . ($share['title'] ?? $share['report_type']),
            'share'       => $share,
            'headers'     => $headers,
            'rows'        => $rows,
            'filters'     => $f,
            'filterText'  => $this->filterSummary($f),
            'recipients'  => $this->shares->recipients($id),
            'paginator'   => new Paginator($rows, $total, $perPage, $page),
        ]);
    }

    /**
     * Let an authorised recipient export the shared view as PDF without the
     * general reports.export permission. Leadership roles can receive a
     * shared report while remaining unable to generate their own reports.
     */
    public function shareExportPdf()
    {
        if (!$this->can('reports.view_shared')) {
            throw new HttpException(403, 'You do not have permission to export shared reports.');
        }

        $id = (int) $this->param('id');
        $share = $this->accessibleShare($id);
        $type = (string) ($share['report_type'] ?? 'weekly');
        if (!in_array($type, self::REPORT_TYPES, true)) {
            $type = 'weekly';
        }
        $this->shares->recordView($id);

        $reference = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) ($share['reference_code'] ?? '')) ?: 'shared';

        return $this->pdfResponse($type, $this->shareFilters($share), 'report-' . $reference . '.pdf');
    }

    public function revoke()
    {
        $id = (int) $this->param('id');
        $user = $this->user();
        $share = $this->shares->find($id);
        if ($share === null) {
            throw new \App\Support\HttpException(404, 'Share not found.');
        }
        $uid = $user ? (int) $user['id'] : 0;
        if (!$this->can('reports.manage_shares') && (int)($share['created_by'] ?? 0) !== $uid) {
            throw new \App\Support\HttpException(403, 'Forbidden.');
        }
        $this->shares->revoke($id, $uid);
        AuditService::log(
            'reports.share.revoked',
            'report_share',
            (string) $id,
            'Revoked report share ' . ($share['reference_code'] ?? ('#' . $id)),
            ['share' => $share],
            'notice'
        );
        Session::flash('success', 'Share revoked.');

        return $this->redirect('reports.index');
    }

    public function deleteGeneration()
    {
        if (!$this->canAny(['reports.delete_own', 'reports.delete_any'])) {
            throw new HttpException(403, 'Forbidden.');
        }

        $id = (int) $this->param('id');
        $deleteAny = $this->can('reports.delete_any');
        $result = $this->lifecycle->deleteGeneration($id, $this->userId(), $deleteAny);

        $message = $result['shares'] > 0
            ? 'Generated report deleted. ' . $result['shares'] . ' linked share(s) were revoked.'
            : 'Generated report deleted.';
        Session::flash('success', $message);

        return $this->redirect('reports.index');
    }

    public function deleteShare()
    {
        if (!$this->canAny(['reports.delete_own', 'reports.delete_any'])) {
            throw new HttpException(403, 'Forbidden.');
        }

        $id = (int) $this->param('id');
        $this->lifecycle->deleteShare($id, $this->userId(), $this->can('reports.delete_any'));
        Session::flash('success', 'Report share deleted.');

        return $this->redirect('reports.index');
    }

    /**
     * Delete several generated reports from the history table at once.
     * Ownership is re-checked for every id so a crafted form cannot delete
     * another user's history.
     */
    public function bulkDeleteGenerations()
    {
        if (!$this->canAny(['reports.delete_own', 'reports.delete_any'])) {
            throw new HttpException(403, 'Forbidden.');
        }

        $ids = $this->bulkIds();
        $deleteAny = $this->can('reports.delete_any');
        $actorId = $this->userId();
        $deleted = 0;
        $shares = 0;

        if ($ids !== []) {
            Database::transaction(function () use ($ids, $deleteAny, $actorId, &$deleted, &$shares): void {
                foreach ($ids as $id) {
                    $generation = $this->generations->findActive($id);
                    if ($generation === null) {
                        continue;
                    }
                    if (!$deleteAny && (int) ($generation['generated_by'] ?? 0) !== (int) $actorId) {
                        continue;
                    }
                    $result = $this->lifecycle->deleteGeneration($id, $actorId, $deleteAny);
                    $deleted++;
                    $shares += $result['shares'];
                }
            });
        }

        if ($deleted === 0) {
            Session::flash('error', 'No selected generated reports could be deleted.');
        } else {
            $message = $deleted . ' generated report(s) deleted.';
            if ($shares > 0) {
                $message .= ' ' . $shares . ' linked share(s) were revoked.';
            }
            Session::flash('success', $message);
        }

        return $this->redirect('reports.index');
    }

    /**
     * Delete several report shares at once, with the same ownership guard.
     */
    public function bulkDeleteShares()
    {
        if (!$this->canAny(['reports.delete_own', 'reports.delete_any'])) {
            throw new HttpException(403, 'Forbidden.');
        }

        $ids = $this->bulkIds();
        $deleteAny = $this->can('reports.delete_any');
        $actorId = $this->userId();
        $deleted = 0;

        if ($ids !== []) {
            Database::transaction(function () use ($ids, $deleteAny, $actorId, &$deleted): void {
                foreach ($ids as $id) {
                    $share = $this->shares->find($id);
                    if ($share === null) {
                        continue;
                    }
                    if (!$deleteAny && (int) ($share['created_by'] ?? 0) !== (int) $actorId) {
                        continue;
                    }
                    $this->lifecycle->deleteShare($id, $actorId, $deleteAny);
                    $deleted++;
                }
            });
        }

        Session::flash(
            $deleted > 0 ? 'success' : 'error',
            $deleted > 0 ? $deleted . ' report share(s) deleted.' : 'No selected report shares could be deleted.'
        );

        return $this->redirect('reports.index');
    }

    /** @return array<int,int> */
    private function bulkIds(): array
    {
        $ids = $this->post('ids', []);
        if (!is_array($ids)) {
            return [];
        }

        $unique = [];
        foreach ($ids as $id) {
            $value = (int) $id;
            if ($value > 0) {
                $unique[$value] = $value;
            }
        }

        return array_values($unique);
    }
}
