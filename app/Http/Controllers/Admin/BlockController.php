<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockRepository;
use App\Services\AdminForceDeleteService;
use App\Services\AuditService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

/**
 * Campus block (building) administration.
 */
final class BlockController extends Controller
{
    private BlockRepository $blocks;

    public function __construct()
    {
        $this->blocks = new BlockRepository();
    }

    public function index()
    {
        $filters = [
            'search' => trim((string) $this->query('search', '')),
            'status' => (string) $this->query('status', ''),
        ];

        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $result = $this->blocks->paginate($filters, $perPage, $offset);

        return $this->view('admin/blocks/index', [
            'title'      => 'Blocks',
            'blocks'     => $result['items'],
            'paginator'  => new Paginator($result['items'], $result['total'], $perPage, $page),
            'filters'    => $filters,
            'archived'   => Database::fetchAll(
                'SELECT id, code, name FROM blocks WHERE deleted_at IS NOT NULL ORDER BY name ASC LIMIT 20'
            ),
            'queryString' => http_build_query(array_filter([
                'search' => $filters['search'],
                'status' => $filters['status'],
            ])),
        ]);
    }

    public function create()
    {
        return $this->view('admin/blocks/create', ['title' => 'Create block']);
    }

    public function store()
    {
        $code = strtoupper(trim((string) $this->post('code', '')));
        $name = trim((string) $this->post('name', ''));

        $validator = $this->validate(
            ['code' => $code, 'name' => $name],
            [
                'code' => 'required|string|max:30|regex:/^[A-Z0-9_-]+$/',
                'name' => 'required|string|max:120',
            ],
            ['code' => 'Block code', 'name' => 'Block name']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.blocks.create');
        }

        if ($this->blocks->findByCode($code) !== null) {
            Session::flash('error', 'A block with this code already exists.');

            return $this->redirect('admin.blocks.create');
        }

        $id = $this->blocks->create([
            'code'        => $code,
            'name'        => $name,
            'description' => trim((string) $this->post('description', '')) ?: null,
            'address'     => trim((string) $this->post('address', '')) ?: null,
            'is_active'   => $this->post('is_active') ? 1 : 0,
            'sort_order'  => (int) $this->post('sort_order', 0),
            'created_by'  => $this->userId(),
        ]);

        AuditService::log('blocks.created', 'block', (string) $id, 'Created block ' . $code, ['code' => $code, 'name' => $name]);

        Session::flash('success', 'The block has been created.');

        return $this->redirect('admin.blocks.index');
    }

    public function edit()
    {
        $block = $this->blocks->find($this->intParam('id'));

        if ($block === null) {
            Session::flash('error', 'Block not found.');

            return $this->redirect('admin.blocks.index');
        }

        return $this->view('admin/blocks/edit', [
            'title' => 'Edit block · ' . $block['code'],
            'block' => $block,
        ]);
    }

    public function update()
    {
        $id = $this->intParam('id');
        $block = $this->blocks->find($id);

        if ($block === null) {
            Session::flash('error', 'Block not found.');

            return $this->redirect('admin.blocks.index');
        }

        $code = strtoupper(trim((string) $this->post('code', '')));
        $name = trim((string) $this->post('name', ''));

        $validator = $this->validate(
            ['code' => $code, 'name' => $name],
            [
                'code' => 'required|string|max:30|regex:/^[A-Z0-9_-]+$/',
                'name' => 'required|string|max:120',
            ],
            ['code' => 'Block code', 'name' => 'Block name']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.blocks.edit', ['id' => $id]);
        }

        $existing = $this->blocks->findByCode($code);

        if ($existing !== null && (int) $existing['id'] !== $id) {
            Session::flash('error', 'A block with this code already exists.');

            return $this->redirect('admin.blocks.edit', ['id' => $id]);
        }

        $this->blocks->update($id, [
            'code'        => $code,
            'name'        => $name,
            'description' => trim((string) $this->post('description', '')) ?: null,
            'address'     => trim((string) $this->post('address', '')) ?: null,
            'is_active'   => $this->post('is_active') ? 1 : 0,
            'sort_order'  => (int) $this->post('sort_order', 0),
        ]);

        AuditService::log('blocks.updated', 'block', (string) $id, 'Updated block ' . $code, ['code' => $code]);

        Session::flash('success', 'The block has been saved.');

        return $this->redirect('admin.blocks.edit', ['id' => $id]);
    }

    public function archive()
    {
        $id = $this->intParam('id');
        $block = $this->blocks->find($id);

        if ($block === null) {
            Session::flash('error', 'Block not found.');

            return $this->redirect('admin.blocks.index');
        }

        if ($this->blocks->countLabs($id) > 0) {
            Session::flash('error', "Remove or archive this block's labs before archiving the block.");

            return $this->redirect('admin.blocks.edit', ['id' => $id]);
        }

        $this->blocks->softDelete($id);

        AuditService::log('blocks.archived', 'block', (string) $id, 'Archived block ' . $block['code']);

        Session::flash('success', 'The block has been archived.');

        return $this->redirect('admin.blocks.index');
    }

    public function restore()
    {
        $id = $this->intParam('id');
        $block = Database::fetchOne('SELECT id, code FROM blocks WHERE id = :id AND deleted_at IS NOT NULL', ['id' => $id]);

        if ($block === null) {
            Session::flash('error', 'Archived block not found.');

            return $this->redirect('admin.blocks.index');
        }

        $this->blocks->restore($id);

        AuditService::log('blocks.restored', 'block', (string) $id, 'Restored block ' . $block['code']);

        Session::flash('success', 'The block has been restored.');

        return $this->redirect('admin.blocks.index');
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $block = Database::fetchOne('SELECT id, code FROM blocks WHERE id = :id', ['id' => $id]);

        if ($block === null) {
            Session::flash('error', 'Block not found.');
            return $this->redirect('admin.blocks.index');
        }

        $check = \App\Services\AdminDeletionService::forBlock($id);
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));
            return $this->redirect('admin.blocks.index');
        }

        try {
            $this->blocks->delete($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot delete this block due to database constraints. ' . \App\Services\AdminDeletionService::formatExplanation($check));
            return $this->redirect('admin.blocks.index');
        }

        AuditService::log('blocks.deleted', 'block', (string) $id, 'Deleted block ' . ($block['code'] ?? ''), ['block' => $block]);

        Session::flash('success', 'The block has been permanently deleted.');
        return $this->redirect('admin.blocks.index');
    }

    /**
     * Administrator-only destructive delete: removes the block, its labs, and
     * every dependent requirement/inspection/answer/damage record first.
     */
    public function forceDestroy()
    {
        $id = $this->intParam('id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a block.');
        }

        $block = Database::fetchOne('SELECT id, code, name FROM blocks WHERE id = :id', ['id' => $id]);
        if ($block === null) {
            Session::flash('error', 'Block not found.');

            return $this->redirect('admin.blocks.index');
        }

        try {
            $counts = AdminForceDeleteService::block($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.blocks.index');
        }

        AuditService::log('blocks.force_deleted', 'block', (string) $id, 'Force-deleted block ' . ($block['code'] ?? '') . ' and dependent data', ['block' => $block, 'deleted' => $counts]);
        Session::flash('success', sprintf(
            'Force-deleted block "%s" and its dependent data (labs: %d, inspections: %d, requirements: %d, damage reports: %d).',
            (string) ($block['name'] ?? $block['code'] ?? ''),
            (int) ($counts['labs'] ?? 0),
            (int) ($counts['inspections'] ?? 0),
            (int) ($counts['requirements'] ?? 0),
            (int) ($counts['damage_reports'] ?? 0)
        ));

        return $this->redirect('admin.blocks.index');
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
            Session::flash('error', 'Select at least one block and choose a bulk action.');

            return $this->redirect('admin.blocks.index');
        }

        $allowed = ['archive', 'activate', 'deactivate', 'delete'];
        if (!in_array($action, $allowed, true)) {
            Session::flash('error', 'Invalid bulk action.');

            return $this->redirect('admin.blocks.index');
        }

        $done = 0;
        $skipped = 0;
        $reasons = [];

        foreach ($ids as $id) {
            $block = Database::fetchOne('SELECT id, code FROM blocks WHERE id = :id', ['id' => $id]);
            if ($block === null) {
                $skipped++;
                continue;
            }

            try {
                if ($action === 'archive') {
                    $activeBlock = $this->blocks->find($id);
                    if ($activeBlock === null || $this->blocks->countLabs($id) > 0) {
                        $skipped++;
                        continue;
                    }
                    $this->blocks->softDelete($id);
                    AuditService::log('blocks.archived', 'block', (string) $id, 'Archived block ' . $block['code'], ['bulk' => true]);
                    $done++;
                } elseif ($action === 'activate') {
                    $this->blocks->update($id, ['is_active' => 1, 'deleted_at' => null]);
                    AuditService::log('blocks.updated', 'block', (string) $id, 'Activated block ' . $block['code'], ['bulk' => true, 'is_active' => 1]);
                    $done++;
                } elseif ($action === 'deactivate') {
                    $this->blocks->update($id, ['is_active' => 0]);
                    AuditService::log('blocks.updated', 'block', (string) $id, 'Deactivated block ' . $block['code'], ['bulk' => true, 'is_active' => 0]);
                    $done++;
                } elseif ($action === 'delete') {
                    $check = \App\Services\AdminDeletionService::forBlock($id);
                    if (!$check['deletable']) {
                        $skipped++;
                        $reasons[] = $block['code'] . ': ' . \App\Services\AdminDeletionService::formatExplanation($check);
                        continue;
                    }
                    $this->blocks->delete($id);
                    AuditService::log('blocks.deleted', 'block', (string) $id, 'Deleted block ' . $block['code'], ['bulk' => true]);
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
        $msg = $done . ' block(s) ' . $label . '.';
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

        return $this->redirect('admin.blocks.index');
    }
}
