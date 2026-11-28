<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockRepository;
use App\Models\LabRepository;
use App\Services\AdminForceDeleteService;
use App\Services\AuditService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

/**
 * Lab administration.
 */
final class LabController extends Controller
{
    private LabRepository $labs;

    private BlockRepository $blocks;

    public function __construct()
    {
        $this->labs = new LabRepository();
        $this->blocks = new BlockRepository();
    }

    /**
     * @return array{inspection_mode:string,quick_pc_count:int,quick_pc_columns:int,quick_multimedia_count:int}
     */
    private function inspectionConfig(): array
    {
        return [
            'inspection_mode'       => (string) $this->post('inspection_mode', 'detailed'),
            'quick_pc_count'        => (int) $this->post('quick_pc_count', 40),
            'quick_pc_columns'      => (int) $this->post('quick_pc_columns', 4),
            'quick_multimedia_count'=> (int) $this->post('quick_multimedia_count', 1),
        ];
    }

    public function index()
    {
        $filters = [
            'search'   => trim((string) $this->query('search', '')),
            'block_id' => (int) $this->query('block_id', 0),
            'status'   => (string) $this->query('status', ''),
        ];

        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $result = $this->labs->paginate($filters, $perPage, $offset);

        return $this->view('admin/labs/index', [
            'title'       => 'Labs',
            'labs'        => $result['items'],
            'paginator'   => new Paginator($result['items'], $result['total'], $perPage, $page),
            'filters'     => $filters,
            'blocks'      => $this->blocks->allActive(),
            'archived'    => Database::fetchAll(
                'SELECT l.id, l.code, l.name, b.code AS block_code
                 FROM labs l JOIN blocks b ON b.id = l.block_id
                 WHERE l.deleted_at IS NOT NULL ORDER BY l.name ASC LIMIT 20'
            ),
            'queryString' => http_build_query(array_filter([
                'search'   => $filters['search'],
                'block_id' => $filters['block_id'] ?: null,
                'status'   => $filters['status'],
            ])),
        ]);
    }

    public function create()
    {
        return $this->view('admin/labs/create', [
            'title'  => 'Create Lab',
            'blocks' => $this->blocks->allActive(),
        ]);
    }

    public function store()
    {
        $blockId = (int) $this->post('block_id', 0);
        $code = strtoupper(trim((string) $this->post('code', '')));
        $name = trim((string) $this->post('name', ''));

        $config = $this->inspectionConfig();
        $validator = $this->validate(
            ['block_id' => $blockId, 'code' => $code, 'name' => $name] + $config,
            [
                'block_id'              => 'required|integer',
                'code'                  => 'required|string|max:30|regex:/^[A-Z0-9_-]+$/',
                'name'                  => 'required|string|max:120',
                'inspection_mode'       => 'required|in:detailed,quick',
                'quick_pc_count'        => 'required|integer|min:1|max:200',
                'quick_pc_columns'      => 'required|integer|min:1|max:10',
                'quick_multimedia_count'=> 'required|integer|min:0|max:20',
            ],
            [
                'block_id'              => 'Block',
                'code'                  => 'Lab code',
                'name'                  => 'Lab name',
                'inspection_mode'       => 'Inspection mode',
                'quick_pc_count'        => 'PC count',
                'quick_pc_columns'      => 'Grid columns',
                'quick_multimedia_count'=> 'Multimedia count',
            ]
        );

        if ($validator->fails() || $blockId === 0) {
            Session::flash('error', $validator->fails()
                ? implode(' ', $validator->errors())
                : 'Choose a block for this lab.');
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.labs.create');
        }

        if ($this->blocks->find($blockId) === null) {
            Session::flash('error', 'The selected block does not exist.');

            return $this->redirect('admin.labs.create');
        }

        if ($this->labs->findByCode($blockId, $code) !== null) {
            Session::flash('error', 'A lab with this code already exists in the selected block.');

            return $this->redirect('admin.labs.create');
        }

        $id = $this->labs->create([
            'block_id'            => $blockId,
            'code'                => $code,
            'name'                => $name,
            'room_no'             => trim((string) $this->post('room_no', '')) ?: null,
            'floor'               => trim((string) $this->post('floor', '')) ?: null,
            'description'         => trim((string) $this->post('description', '')) ?: null,
            'is_active'           => $this->post('is_active') ? 1 : 0,
            'requires_inspection'   => $this->post('requires_inspection') ? 1 : 0,
            'inspection_mode'       => $config['inspection_mode'],
            'quick_pc_count'        => $config['quick_pc_count'],
            'quick_pc_columns'      => $config['quick_pc_columns'],
            'quick_multimedia_count'=> $config['quick_multimedia_count'],
            'sort_order'          => (int) $this->post('sort_order', 0),
            'created_by'          => $this->userId(),
        ]);

        AuditService::log('labs.created', 'lab', (string) $id, 'Created Lab ' . $code, ['code' => $code, 'block_id' => $blockId]);

        Session::flash('success', 'The lab has been created.');

        return $this->redirect('admin.labs.index');
    }

    public function edit()
    {
        $lab = $this->labs->find($this->intParam('id'));

        if ($lab === null) {
            Session::flash('error', 'Lab not found.');

            return $this->redirect('admin.labs.index');
        }

        return $this->view('admin/labs/edit', [
            'title'  => 'Edit lab · ' . $lab['code'],
            'lab'    => $lab,
            'blocks' => $this->blocks->allActive(),
        ]);
    }

    public function update()
    {
        $id = $this->intParam('id');
        $lab = $this->labs->find($id);

        if ($lab === null) {
            Session::flash('error', 'Lab not found.');

            return $this->redirect('admin.labs.index');
        }

        $blockId = (int) $this->post('block_id', 0);
        $code = strtoupper(trim((string) $this->post('code', '')));
        $name = trim((string) $this->post('name', ''));

        $config = $this->inspectionConfig();
        $validator = $this->validate(
            ['block_id' => $blockId, 'code' => $code, 'name' => $name] + $config,
            [
                'block_id'              => 'required|integer',
                'code'                  => 'required|string|max:30|regex:/^[A-Z0-9_-]+$/',
                'name'                  => 'required|string|max:120',
                'inspection_mode'       => 'required|in:detailed,quick',
                'quick_pc_count'        => 'required|integer|min:1|max:200',
                'quick_pc_columns'      => 'required|integer|min:1|max:10',
                'quick_multimedia_count'=> 'required|integer|min:0|max:20',
            ],
            [
                'block_id'              => 'Block',
                'code'                  => 'Lab code',
                'name'                  => 'Lab name',
                'inspection_mode'       => 'Inspection mode',
                'quick_pc_count'        => 'PC count',
                'quick_pc_columns'      => 'Grid columns',
                'quick_multimedia_count'=> 'Multimedia count',
            ]
        );

        if ($validator->fails() || $blockId === 0) {
            Session::flash('error', $validator->fails()
                ? implode(' ', $validator->errors())
                : 'Choose a block for this lab.');

            return $this->redirect('admin.labs.edit', ['id' => $id]);
        }

        if ($this->blocks->find($blockId) === null) {
            Session::flash('error', 'The selected block does not exist.');

            return $this->redirect('admin.labs.edit', ['id' => $id]);
        }

        $existing = $this->labs->findByCode($blockId, $code);

        if ($existing !== null && (int) $existing['id'] !== $id) {
            Session::flash('error', 'A lab with this code already exists in the selected block.');

            return $this->redirect('admin.labs.edit', ['id' => $id]);
        }

        $this->labs->update($id, [
            'block_id'            => $blockId,
            'code'                => $code,
            'name'                => $name,
            'room_no'             => trim((string) $this->post('room_no', '')) ?: null,
            'floor'               => trim((string) $this->post('floor', '')) ?: null,
            'description'         => trim((string) $this->post('description', '')) ?: null,
            'is_active'           => $this->post('is_active') ? 1 : 0,
            'requires_inspection'   => $this->post('requires_inspection') ? 1 : 0,
            'inspection_mode'       => $config['inspection_mode'],
            'quick_pc_count'        => $config['quick_pc_count'],
            'quick_pc_columns'      => $config['quick_pc_columns'],
            'quick_multimedia_count'=> $config['quick_multimedia_count'],
            'sort_order'          => (int) $this->post('sort_order', 0),
        ]);

        AuditService::log('labs.updated', 'lab', (string) $id, 'Updated Lab ' . $code, ['code' => $code]);

        Session::flash('success', 'The lab has been saved.');

        return $this->redirect('admin.labs.edit', ['id' => $id]);
    }

    public function archive()
    {
        $id = $this->intParam('id');
        $lab = $this->labs->find($id);

        if ($lab === null) {
            Session::flash('error', 'Lab not found.');

            return $this->redirect('admin.labs.index');
        }

        $this->labs->softDelete($id);

        AuditService::log('labs.archived', 'lab', (string) $id, 'Archived Lab ' . $lab['code']);

        Session::flash('success', 'The lab has been archived.');

        return $this->redirect('admin.labs.index');
    }

    public function restore()
    {
        $id = $this->intParam('id');
        $lab = Database::fetchOne(
            'SELECT id, code FROM labs WHERE id = :id AND deleted_at IS NOT NULL',
            ['id' => $id]
        );

        if ($lab === null) {
            Session::flash('error', 'Archived Lab not found.');

            return $this->redirect('admin.labs.index');
        }

        $this->labs->restore($id);

        AuditService::log('labs.restored', 'lab', (string) $id, 'Restored Lab ' . $lab['code']);

        Session::flash('success', 'The lab has been restored.');

        return $this->redirect('admin.labs.index');
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $lab = Database::fetchOne('SELECT id, code FROM labs WHERE id = :id', ['id' => $id]);

        if ($lab === null) {
            Session::flash('error', 'Lab not found.');
            return $this->redirect('admin.labs.index');
        }

        $check = \App\Services\AdminDeletionService::forLab($id);
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));
            return $this->redirect('admin.labs.index');
        }

        try {
            $this->labs->delete($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot delete this lab due to database constraints. ' . \App\Services\AdminDeletionService::formatExplanation($check));
            return $this->redirect('admin.labs.index');
        }

        AuditService::log('labs.deleted', 'lab', (string) $id, 'Deleted Lab ' . ($lab['code'] ?? ''), ['lab' => $lab]);

        Session::flash('success', 'The lab has been permanently deleted.');
        return $this->redirect('admin.labs.index');
    }

    /**
     * Administrator-only destructive delete: removes the lab and every
     * dependent requirement/inspection/answer/damage record first.
     */
    public function forceDestroy()
    {
        $id = $this->intParam('id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a lab.');
        }

        $lab = Database::fetchOne('SELECT id, code, name FROM labs WHERE id = :id', ['id' => $id]);
        if ($lab === null) {
            Session::flash('error', 'Lab not found.');

            return $this->redirect('admin.labs.index');
        }

        try {
            $counts = AdminForceDeleteService::lab($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.labs.index');
        }

        AuditService::log('labs.force_deleted', 'lab', (string) $id, 'Force-deleted Lab ' . ($lab['code'] ?? '') . ' and dependent data', ['lab' => $lab, 'deleted' => $counts]);
        Session::flash('success', sprintf(
            'Force-deleted lab "%s" and its dependent data (inspections: %d, requirements: %d, damage reports: %d, schedule links: %d).',
            (string) ($lab['name'] ?? $lab['code'] ?? ''),
            (int) ($counts['inspections'] ?? 0),
            (int) ($counts['requirements'] ?? 0),
            (int) ($counts['damage_reports'] ?? 0),
            (int) ($counts['schedule_labs'] ?? 0)
        ));

        return $this->redirect('admin.labs.index');
    }

    public function bulk()
    {
        $action = (string) $this->post('bulk_action', '');
        $ids = $this->post('ids', []);
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($v) => $v > 0)));

        if ($action === '' || $ids === []) {
            Session::flash('error', 'Select at least one lab and choose a bulk action.');

            return $this->redirect('admin.labs.index');
        }

        $allowed = ['archive', 'activate', 'deactivate', 'delete'];
        if (!in_array($action, $allowed, true)) {
            Session::flash('error', 'Invalid bulk action.');

            return $this->redirect('admin.labs.index');
        }

        $done = 0;
        $skipped = 0;
        $reasons = [];

        foreach ($ids as $id) {
            $lab = Database::fetchOne('SELECT id, code FROM labs WHERE id = :id', ['id' => $id]);
            if ($lab === null) {
                $skipped++;
                continue;
            }

            try {
                if ($action === 'archive') {
                    $activeLab = $this->labs->find($id);
                    if ($activeLab === null) {
                        $skipped++;
                        continue;
                    }
                    $this->labs->softDelete($id);
                    AuditService::log('labs.archived', 'lab', (string) $id, 'Archived Lab ' . $lab['code'], ['bulk' => true]);
                    $done++;
                } elseif ($action === 'activate') {
                    $this->labs->update($id, ['is_active' => 1, 'deleted_at' => null]);
                    AuditService::log('labs.updated', 'lab', (string) $id, 'Activated Lab ' . $lab['code'], ['bulk' => true, 'is_active' => 1]);
                    $done++;
                } elseif ($action === 'deactivate') {
                    $this->labs->update($id, ['is_active' => 0]);
                    AuditService::log('labs.updated', 'lab', (string) $id, 'Deactivated Lab ' . $lab['code'], ['bulk' => true, 'is_active' => 0]);
                    $done++;
                } elseif ($action === 'delete') {
                    $check = \App\Services\AdminDeletionService::forLab($id);
                    if (!$check['deletable']) {
                        $skipped++;
                        $reasons[] = $lab['code'] . ': ' . \App\Services\AdminDeletionService::formatExplanation($check);
                        continue;
                    }
                    $this->labs->delete($id);
                    AuditService::log('labs.deleted', 'lab', (string) $id, 'Deleted Lab ' . $lab['code'], ['bulk' => true]);
                    $done++;
                }
            } catch (\Throwable $e) {
                $skipped++;
            }
        }

        $label = match ($action) {
            'archive' => 'archived',
            'activate' => 'activated',
            'deactivate' => 'deactivated',
            'delete' => 'deleted',
            default => 'updated',
        };
        $msg = $done . ' lab(s) ' . $label . '.';
        if ($skipped > 0) {
            $msg .= ' ' . $skipped . ' skipped.';
            if ($reasons !== []) {
                $msg .= ' Details: ' . implode(' | ', array_slice($reasons, 0, 3));
                if (count($reasons) > 3) {
                    $msg .= ' (+' . (count($reasons) - 3) . ' more)';
                }
            }
        }
        Session::flash($done > 0 ? 'success' : 'error', $msg);

        return $this->redirect('admin.labs.index');
    }
}
