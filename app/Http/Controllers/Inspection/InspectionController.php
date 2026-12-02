<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inspection;

use App\Http\Controllers\Controller;
use App\Models\BlockRepository;
use App\Models\InspectionRepository;
use App\Models\LabRepository;
use App\Models\UserRepository;
use App\Services\AuditService;
use App\Services\InspectionService;
use App\Services\ReinspectionService;
use App\Services\ReportScopeService;
use App\Services\SchedulingService;
use App\Services\UserVisibilityService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

final class InspectionController extends Controller
{
    private InspectionRepository $inspections;

    private InspectionService $service;

    private BlockRepository $blocks;

    private LabRepository $labs;

    private UserRepository $users;

    private UserVisibilityService $visibility;

    public function __construct()
    {
        $this->inspections = new InspectionRepository();
        $this->service = new InspectionService();
        $this->blocks = new BlockRepository();
        $this->labs = new LabRepository();
        $this->users = new UserRepository();
        $this->visibility = new UserVisibilityService();
    }

    /**
     * @return array<int|string,mixed>
     */
    private function quickArray(string $key): array
    {
        $value = $this->post($key, []);

        return is_array($value) ? $value : [];
    }

    public function index()
    {
        $user = $this->user();
        $uid = (int) ($user['id'] ?? 0);

        SchedulingService::refreshRequirementStatuses();

        $perPage = 25;
        $requirementsPage = max(1, (int) $this->query('requirements_page', 1));
        $historyPage = max(1, (int) $this->query('history_page', 1));

        // Managers (and higher roles) need a university-wide submitted view on
        // the main inspections screen. An IT Executive stays personal even if
        // view_all was delegated, so a crafted filter cannot widen their scope.
        $canViewAllSubmitted = $this->can('inspections.view_all')
            && !(new ReportScopeService())->isExecutiveOnly($uid);
        $allInspections = [];
        $allFilters = [];
        $allBlocks = [];
        $allLabs = [];
        $allUsers = [];
        $allQueryString = '';
        $allPage = 1;
        $allTotal = 0;

        if ($canViewAllSubmitted) {
            foreach (['from', 'to', 'block_id', 'lab_id', 'exec_id', 'result', 'failed', 'req_status'] as $key) {
                $value = $_GET[$key] ?? '';
                $allFilters[$key] = is_scalar($value) ? (string) $value : '';
            }
            $allPage = max(1, (int) $this->query('all_inspections_page', 1));
            // The same role-aware account visibility used by the admin register
            // drives this picker and caps the rows a crafted filter can reach.
            $allUsers = $this->visibility->visible($uid, true);
            $visibleIds = array_values(array_map('intval', array_column($allUsers, 'id')));
            $requestedExecId = (int) ($allFilters['exec_id'] ?? 0);
            $allFilters['exec_id'] = $requestedExecId > 0 && in_array($requestedExecId, $visibleIds, true)
                ? (string) $requestedExecId
                : '';
            $submittedFilters = $allFilters;
            $submittedFilters['allowed_inspector_ids'] = $visibleIds;
            $allResult = $this->inspections->allSubmittedPaginated(
                $submittedFilters,
                $perPage,
                ($allPage - 1) * $perPage
            );
            $allInspections = $allResult['items'];
            $allTotal = (int) $allResult['total'];
            $allBlocks = $this->blocks->allActive();
            $allLabs = $this->labs->paginate([], 200, 0)['items'];
            $allQueryString = http_build_query(array_filter(
                $allFilters,
                static fn ($value) => $value !== ''
            ));
        }

        $requirementsResult = $this->inspections->requirementsForUserPaginated(
            $uid,
            $this->can('inspections.submit'),
            $perPage,
            ($requirementsPage - 1) * $perPage
        );
        $historyResult = $this->inspections->inspectionsForUserPaginated(
            $uid,
            $perPage,
            ($historyPage - 1) * $perPage
        );
        // Missed work is not actionable, but the executive still needs to see
        // it alongside their outstanding work and submitted history.
        $missedRequirements = $this->inspections->missedRequirementsForUser($uid);

        return $this->view('inspections/index', [
            'title'                 => 'My Inspections',
            'requirements'          => $requirementsResult['items'],
            'missedRequirements'    => $missedRequirements,
            'history'               => $historyResult['items'],
            'requirementsPaginator' => new Paginator($requirementsResult['items'], (int) $requirementsResult['total'], $perPage, $requirementsPage),
            'historyPaginator'      => new Paginator($historyResult['items'], (int) $historyResult['total'], $perPage, $historyPage),
            'canViewAllSubmitted'   => $canViewAllSubmitted,
            'allInspections'        => $allInspections,
            'allInspectionsPaginator' => new Paginator($allInspections, $allTotal, $perPage, $allPage),
            'allFilters'            => $allFilters,
            'allBlocks'             => $allBlocks,
            'allLabs'               => $allLabs,
            'allUsers'              => $allUsers,
            'allQueryString'        => $allQueryString,
        ]);
    }

    public function show()
    {
        $id = $this->intParam('id');
        $inspection = $this->inspections->findInspection($id);
        if ($inspection === null) {
            throw new HttpException(404, 'Inspection not found.');
        }

        $user = $this->user();
        $uid = (int) ($user['id'] ?? 0);
        if ((int) $inspection['inspector_id'] !== $uid && !$this->can('inspections.view_all')) {
            throw new HttpException(403, 'Forbidden.');
        }

        $answers = $this->inspections->answersFor($id);
        $quickAssets = ($inspection['mode'] ?? 'detailed') === 'quick'
            ? $this->inspections->quickAssetsFor($id)
            : [];
        // Older rows may predate the reinspection link, so fall back to the
        // next submission for the same requirement.
        $replacement = Database::fetchOne(
            "SELECT i.id, i.reference_number
             FROM inspections i
             WHERE (i.reinspection_of_id = :id OR (i.requirement_id = :rid AND i.id > :id))
               AND i.status <> 'void'
             ORDER BY i.id DESC LIMIT 1",
            ['id' => $id, 'rid' => (int) ($inspection['requirement_id'] ?? 0)]
        );

        $isSuperseded = (string) ($inspection['status'] ?? '') === 'superseded' || $replacement !== null;
        $windowOpen = (int) ($inspection['reinspection_window_open'] ?? 0) === 1;
        $requirementStatus = (string) ($inspection['requirement_status'] ?? '');
        $canRequestReinspection = $this->can('inspections.reinspect')
            && !$isSuperseded
            && (string) ($inspection['status'] ?? '') === 'submitted'
            && $requirementStatus === 'submitted'
            && $windowOpen;

        $reinspectionNote = null;
        $reinspectionCandidates = [];
        if ($canRequestReinspection) {
            $reinspectionCandidates = (new ReinspectionService())->candidates($inspection);
            if ($reinspectionCandidates === []) {
                $canRequestReinspection = false;
                $reinspectionNote = 'No active executive is available to receive a reinspection for this requirement.';
            }
        }

        if ($this->can('inspections.reinspect') && !$isSuperseded && (string) ($inspection['status'] ?? '') === 'submitted') {
            if ($requirementStatus !== '') {
                if ($requirementStatus !== 'submitted') {
                    $reinspectionNote = 'This requirement has already been sent for reinspection.';
                } elseif (!$windowOpen) {
                    $closesAt = format_datetime($inspection['reinspection_window_closes_at'] ?? null, 'M j, Y H:i');
                    $reinspectionNote = $closesAt !== ''
                        ? 'The reinspection window closed on ' . $closesAt . '. Reinspection is no longer available.'
                        : 'The reinspection window is closed. Reinspection is no longer available.';
                }
            }
        }

        return $this->view('inspections/show', [
            'title'                       => 'Inspection ' . ($inspection['reference_number'] ?? ''),
            'inspection'                  => $inspection,
            'answers'                     => $answers,
            'quick_assets'                => $quickAssets,
            'replacement'                 => $replacement,
            'is_superseded'               => $isSuperseded,
            'can_request_reinspection'    => $canRequestReinspection,
            'reinspection_candidates'     => $reinspectionCandidates,
            'reinspection_note'           => $reinspectionNote,
        ]);
    }

    public function start()
    {
        $requirementId = $this->intParam('id');
        $user = $this->user();
        $uid = (int) ($user['id'] ?? 0);

        $req = $this->inspections->findRequirement($requirementId);
        if ($req === null) {
            throw new HttpException(404, 'Requirement not found.');
        }
        $assignedExecId = $req['assigned_exec_id'] ?? null;
        $isAssigned = $assignedExecId !== null && (int) $assignedExecId === $uid;
        $isUnassignedAllowed = $assignedExecId === null && $this->can('inspections.submit');
        if (!$isAssigned && !$isUnassignedAllowed && !$this->can('inspections.reinspect')) {
            throw new HttpException(403, 'Forbidden.');
        }

        try {
            $data = $this->service->startInspection($requirementId, $uid, $user);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());

            return $this->redirect('inspections.index');
        }

        if (($data['mode'] ?? 'detailed') === 'quick') {
            return $this->view('inspections/quick_form', [
                'title'       => 'Quick check ' . ($data['requirement']['lab_name'] ?? ''),
                'requirement' => $data['requirement'],
                'quick'       => $data['quick'],
            ]);
        }

        return $this->view('inspections/form', [
            'title'       => 'Inspect ' . ($data['requirement']['lab_name'] ?? ''),
            'requirement' => $data['requirement'],
            'template'    => $data['template'],
            'groups'      => $data['groups'],
            'items'       => $data['items'],
        ]);
    }

    public function submit()
    {
        $requirementId = $this->intParam('id');
        $user = $this->user();
        $uid = (int) ($user['id'] ?? 0);

        $req = $this->inspections->findRequirement($requirementId);
        if ($req === null) {
            throw new HttpException(404, 'Requirement not found.');
        }
        $assignedExecId = $req['assigned_exec_id'] ?? null;
        $isAssigned = $assignedExecId !== null && (int) $assignedExecId === $uid;
        $isUnassignedAllowed = $assignedExecId === null && $this->can('inspections.submit');
        if (!$isAssigned && !$isUnassignedAllowed && !$this->can('inspections.reinspect')) {
            throw new HttpException(403, 'Forbidden.');
        }

        $answers = $this->post('answers', []);
        if (!is_array($answers)) {
            $answers = [];
        }

        $normalized = [];
        foreach ($answers as $key => $value) {
            if (is_string($value) && in_array($value, ['yes', 'no', 'na'], true)) {
                $normalized[(int) $key] = $value;
            }
        }

        $remarks = (string) $this->post('remarks', '');
        $quick = [];
        if (($req['inspection_mode'] ?? 'detailed') === 'quick') {
            $quick = [
                'pc_ok'         => $this->quickArray('pc_ok'),
                'pc_power'      => $this->quickArray('pc_power'),
                'pc_note'       => $this->quickArray('pc_note'),
                'multimedia_ok' => $this->quickArray('multimedia_ok'),
                'multimedia_note'=> $this->quickArray('multimedia_note'),
            ];
        }

        try {
            $inspectionId = $this->service->submit($requirementId, $uid, $normalized, $remarks, $user, $quick);
            Session::flash('success', 'Inspection submitted successfully.');

            return $this->redirect('inspections.show', ['id' => $inspectionId]);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());

            return $this->redirect('inspections.start', ['id' => $requirementId]);
        }
    }

    public function requestReinspection()
    {
        $id = $this->intParam('id');
        $inspection = $this->inspections->findInspection($id);
        if ($inspection === null) {
            throw new HttpException(404, 'Inspection not found.');
        }
        if (!$this->can('inspections.reinspect')) {
            throw new HttpException(403, 'Forbidden.');
        }

        $requirementId = (int) ($inspection['requirement_id'] ?? 0);
        if ($requirementId <= 0) {
            Session::flash('error', 'No linked requirement found for this inspection.');

            return $this->redirect('inspections.show', ['id' => $id]);
        }

        // A superseded/historical row must not reopen a requirement that has
        // already been reinspected.
        if ((string) ($inspection['status'] ?? '') !== 'submitted') {
            Session::flash('error', 'Only the current inspection can be sent for reinspection.');

            return $this->redirect('inspections.show', ['id' => $id]);
        }
        $newerCount = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM inspections
             WHERE requirement_id = :rid AND id > :id AND status <> 'void'",
            ['rid' => $requirementId, 'id' => $id]
        );
        if ($newerCount > 0) {
            Session::flash('error', 'This requirement already has a newer inspection.');

            return $this->redirect('inspections.show', ['id' => $id]);
        }

        // Reinspection must use the same catch-up window as the original
        // submission. Once the slot has closed, a new inspection could never
        // be started, so reopening the requirement would only create dead work.
        $windowOpen = (int) ($inspection['reinspection_window_open'] ?? 0) === 1;
        if (!$windowOpen) {
            $closesAt = format_datetime($inspection['reinspection_window_closes_at'] ?? null, 'M j, Y H:i');
            Session::flash(
                'error',
                $closesAt !== ''
                    ? 'The reinspection window closed on ' . $closesAt . '. Reinspection is no longer available.'
                    : 'The reinspection window is closed. Reinspection is no longer available.'
            );

            return $this->redirect('inspections.show', ['id' => $id]);
        }
        if ((string) ($inspection['requirement_status'] ?? '') !== 'submitted') {
            Session::flash('error', 'This requirement is no longer open for reinspection.');

            return $this->redirect('inspections.show', ['id' => $id]);
        }

        $resolution = (new ReinspectionService())->resolveTarget(
            $inspection,
            (int) $this->post('target_user_id', 0)
        );
        if ($resolution['error'] !== null) {
            Session::flash('error', $resolution['error']);

            return $this->redirect('inspections.show', ['id' => $id]);
        }
        $targetExecId = (int) ($resolution['target_id'] ?? 0);

        try {
            $updated = Database::execute(
                "UPDATE inspection_requirements r
                  JOIN inspections i ON i.requirement_id = r.id
                  JOIN inspection_periods p ON p.id = i.period_id
                 SET r.status = 'reinspection_required',
                     r.assigned_exec_id = :target_exec_id,
                     r.reinspection_requested_by = :uid,
                     r.reinspection_requested_at = NOW(6),
                     r.updated_at = NOW(6)
                 WHERE r.id = :rid
                    AND i.id = :inspection_id
                    AND i.status = 'submitted'
                    AND r.status = 'submitted'
                    AND p.superseded_at IS NULL
                    AND p.closes_at > UTC_TIMESTAMP()",
                [
                    'rid'           => $requirementId,
                    'inspection_id' => $id,
                    'uid'           => (int) ($this->user()['id'] ?? 0),
                    'target_exec_id'=> $targetExecId,
                ]
            );
            if ($updated !== 1) {
                Session::flash('error', 'This requirement is no longer open for reinspection.');

                return $this->redirect('inspections.show', ['id' => $id]);
            }

            AuditService::log(
                'inspections.reinspection.requested',
                'inspection',
                (string) $id,
                'Reinspection requested for ' . (string) ($inspection['reference_number'] ?? $id),
                ['requirement_id' => $requirementId, 'target_exec_id' => $targetExecId],
                'info'
            );
            Session::flash('success', 'Reinspection requested for this requirement.');
        } catch (\Throwable $e) {
            Session::flash('error', 'Unable to request reinspection.');
        }

        return $this->redirect('inspections.show', ['id' => $id]);
    }
}
