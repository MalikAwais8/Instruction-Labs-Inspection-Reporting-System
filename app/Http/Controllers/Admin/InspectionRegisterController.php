<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockRepository;
use App\Models\InspectionRepository;
use App\Models\LabRepository;
use App\Models\UserRepository;
use App\Services\UserVisibilityService;
use App\Support\Database;
use App\Support\Paginator;

final class InspectionRegisterController extends Controller
{
    public function __construct(
        private InspectionRepository $inspections = new InspectionRepository(),
        private BlockRepository $blocks = new BlockRepository(),
        private LabRepository $labs = new LabRepository(),
        private UserRepository $users = new UserRepository(),
        private UserVisibilityService $visibility = new UserVisibilityService()
    ) {
    }

    public function index()
    {
        \App\Services\SchedulingService::refreshRequirementStatuses();

        $filters = [
            'from'      => $_GET['from'] ?? '',
            'to'        => $_GET['to'] ?? '',
            'block_id'  => $_GET['block_id'] ?? '',
            'lab_id'    => $_GET['lab_id'] ?? '',
            'exec_id'   => $_GET['exec_id'] ?? '',
            'status'    => $_GET['status'] ?? '',
            'result'    => $_GET['result'] ?? '',
            'failed'    => $_GET['failed'] ?? '',
            'req_status'=> $_GET['req_status'] ?? '',
        ];

        // Every account list and filter on this screen follows the same
        // role-aware visibility matrix. A crafted exec_id cannot reintroduce
        // an account the actor is not allowed to see.
        $actorId = (int) $this->userId();
        $users = $this->visibility->visible($actorId, true);
        $visibleIds = array_values(array_map('intval', array_column($users, 'id')));
        $requestedExecId = (int) ($filters['exec_id'] ?? 0);
        $filters['exec_id'] = $requestedExecId > 0 && in_array($requestedExecId, $visibleIds, true)
            ? (string) $requestedExecId
            : '';

        // Superseded rows stay in the register for the audit trail. They are
        // flagged in the UI and excluded from result statistics elsewhere.
        $perPage = 25;
        $page = max(1, (int) $this->query('inspections_page', 1));
        // On the admin register, req_status belongs to the requirements table
        // below; it must not also narrow the submitted-inspection history.
        $submittedFilters = $filters;
        unset($submittedFilters['req_status'], $submittedFilters['status']);
        $submittedFilters['allowed_inspector_ids'] = $visibleIds;
        $submitted = $this->inspections->allSubmittedPaginated(
            $submittedFilters,
            $perPage,
            ($page - 1) * $perPage
        );
        $items = $submitted['items'];
        $total = $submitted['total'];

        $reqWhere = ['p.superseded_at IS NULL'];
        $reqParams = [];
        if ($filters['req_status'] !== '') {
            $reqWhere[] = 'r.status = :req_status';
            $reqParams['req_status'] = $filters['req_status'];
        } else {
            $reqWhere[] = "r.status IN ('pending','overdue','reinspection_required')";
        }
        if ($filters['block_id'] !== '') {
            $reqWhere[] = 'r.block_id = :r_block_id';
            $reqParams['r_block_id'] = (int) $filters['block_id'];
        }
        if ($filters['lab_id'] !== '') {
            $reqWhere[] = 'r.lab_id = :r_lab_id';
            $reqParams['r_lab_id'] = (int) $filters['lab_id'];
        }
        if ($filters['exec_id'] !== '') {
            $reqWhere[] = 'r.assigned_exec_id = :r_exec_id';
            $reqParams['r_exec_id'] = (int) $filters['exec_id'];
        }
        $reqWhere[] = $this->visibility->idPredicate($visibleIds, 'r.assigned_exec_id', 'visible_exec_', $reqParams);
        $reqClause = implode(' AND ', $reqWhere);
        $reqTotal = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM inspection_requirements r JOIN inspection_periods p ON p.id = r.period_id WHERE ' . $reqClause,
            $reqParams
        );
        $reqPage = max(1, (int) $this->query('requirements_page', 1));
        $requirements = Database::fetchAll(
            'SELECT r.*, p.period_label, p.due_at, p.closes_at, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name, u.full_name AS exec_name
             FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             JOIN labs l ON l.id = r.lab_id
             JOIN blocks b ON b.id = r.block_id
             LEFT JOIN users u ON u.id = r.assigned_exec_id
             WHERE ' . $reqClause . '
             ORDER BY FIELD(r.status, \'overdue\',\'missed\',\'reinspection_required\',\'pending\'), p.due_at ASC
             LIMIT ' . $perPage . ' OFFSET ' . (($reqPage - 1) * $perPage),
            $reqParams
        );

        $queryString = http_build_query(array_filter($filters, static fn ($value) => $value !== ''));
        $blocks = $this->blocks->allActive();
        $labs = $this->labs->paginate([], 200, 0)['items'];

        return $this->view('admin/inspections/index', [
            'title'        => 'Inspection Register',
            'items'        => $items,
            'requirements' => $requirements,
            'filters'      => $filters,
            'blocks'       => $blocks,
            'labs'         => $labs,
            'users'        => $users,
            'total'        => $total,
            'page'         => $page,
            'perPage'      => $perPage,
            'itemsPaginator' => new Paginator($items, $total, $perPage, $page),
            'requirementsPaginator' => new Paginator($requirements, $reqTotal, $perPage, $reqPage),
            'queryString'  => $queryString,
        ]);
    }
}
