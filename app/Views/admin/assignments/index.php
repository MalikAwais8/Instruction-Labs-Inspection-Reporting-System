<?php
/**
 * @var array<int,array<string,mixed>> $assignments
 * @var array<string,mixed> $paginator
 * @var array<string,mixed> $filters
 * @var array<int,array<string,mixed>> $users
 * @var string $queryString
 */
?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(route('admin.assignments.index')) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="search" class="form-label small">Search</label>
                <input type="search" class="form-control form-control-sm" id="search" name="search"
                       value="<?= e((string) ($filters['search'] ?? '')) ?>" placeholder="User, scope or note">
            </div>
            <div class="col-md-3">
                <label for="user_id" class="form-label small">User</label>
                <select class="form-select form-select-sm" id="user_id" name="user_id">
                    <option value="">All users</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= e((string) $user['id']) ?>"
                            <?= (int) ($filters['user_id'] ?? 0) === (int) $user['id'] ? 'selected' : '' ?>>
                            <?= e((string) $user['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="assignment_type" class="form-label small">Type</label>
                <select class="form-select form-select-sm" id="assignment_type" name="assignment_type">
                    <option value="">All</option>
                    <option value="block" <?= (string) ($filters['assignment_type'] ?? '') === 'block' ? 'selected' : '' ?>>Block</option>
                    <option value="lab" <?= (string) ($filters['assignment_type'] ?? '') === 'lab' ? 'selected' : '' ?>>Lab</option>
                </select>
            </div>
            <div class="col-md-2">
                <label for="status" class="form-label small">Status</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="">All</option>
                    <option value="1" <?= (string) ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>Active</option>
                    <option value="0" <?= (string) ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><?= icon('search') ?> Filter</button>
                <a href="<?= e(route('admin.assignments.index')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
    <p class="small text-secondary mb-0">
        Showing <?= e((string) $paginator->from()) ?>&ndash;<?= e((string) $paginator->to()) ?>
        of <?= e((string) $paginator->total()) ?> assignments
    </p>
    <?php if (can('assignments.manage') || can('assignments.split')): ?>
        <div class="d-flex flex-wrap gap-2">
            <?php if (can('assignments.split')): ?>
                <a href="<?= e(route('admin.assignments.split')) ?>" class="btn btn-sm btn-outline-primary"><?= icon('desktop') ?> Split large lab</a>
            <?php endif; ?>
            <?php if (can('assignments.manage')): ?>
                <a href="<?= e(route('admin.assignments.create')) ?>" class="btn btn-sm btn-primary"><?= icon('plus') ?> Create assignment</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card shadow-sm">
    <?php if ($assignments === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No assignments match the current filters.</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th scope="col">User</th>
                <th scope="col">Type</th>
                <th scope="col">Scope</th>
                <th scope="col">Effective</th>
                <th scope="col">Assigned by</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($assignments as $row): ?>
                <?php
                $scope = $row['assignment_type'] === 'block'
                    ? trim((string) ($row['block_code'] ?? '')) . ' — ' . trim((string) ($row['block_name'] ?? ''))
                    : trim((string) ($row['lab_code'] ?? '')) . ' — ' . trim((string) ($row['lab_name'] ?? ''));
                if (($row['pc_start'] ?? null) !== null && ($row['pc_end'] ?? null) !== null) {
                    $scope .= ' · PCs ' . (int) $row['pc_start'] . '–' . (int) $row['pc_end'];
                }
                $effective = (string) $row['effective_from'] . ' → ' . (($row['effective_to'] ?? '') !== '' ? (string) $row['effective_to'] : 'open');
                ?>
                <tr>
                    <td>
                        <?= e((string) $row['user_name']) ?>
                        <div class="small text-secondary"><?= e((string) $row['user_email']) ?></div>
                    </td>
                    <td>
                        <span class="badge <?= $row['assignment_type'] === 'block' ? 'text-bg-primary' : 'text-bg-info' ?>">
                            <?= e((string) $row['assignment_type']) ?>
                        </span>
                    </td>
                    <td class="small"><?= e($scope) ?></td>
                    <td class="small text-nowrap"><?= e($effective) ?></td>
                    <td class="small text-secondary"><?= e((string) ($row['assigned_by_name'] ?? '—')) ?></td>
                    <td>
                        <span class="badge <?= (int) $row['is_active'] === 1 ? 'text-bg-success' : 'text-bg-secondary' ?>">
                            <?= (int) $row['is_active'] === 1 ? 'active' : 'inactive' ?>
                        </span>
                    </td>
                    <td class="text-end">
                        <?php if (can('assignments.manage')): ?>
                            <a href="<?= e(route('admin.assignments.edit', ['id' => $row['id']])) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                            <?php if ((int) $row['is_active'] === 1): ?>
                                <form method="post" action="<?= e(route('admin.assignments.destroy', ['id' => $row['id']])) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-warning" data-confirm="Deactivate this assignment?">Deactivate</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= e(route('admin.assignments.delete', ['id' => $row['id']])) ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Permanently delete this assignment? This cannot be undone.">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($assignments !== []): ?>
    <?= pagination($paginator, $queryString !== '' ? '?' . $queryString : '', 'Assignment list pages') ?>
<?php endif; ?>
