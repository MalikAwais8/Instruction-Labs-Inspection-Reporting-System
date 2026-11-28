<?php
/**
 * @var array<int,array<string,mixed>> $blocks
 * @var array<string,mixed> $paginator
 * @var array<string,mixed> $filters
 * @var string $queryString
 */
?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(route('admin.blocks.index')) ?>" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="search" class="form-label small">Search</label>
                <input type="search" class="form-control form-control-sm" id="search" name="search"
                       value="<?= e((string) ($filters['search'] ?? '')) ?>" placeholder="Code, name or address">
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small">Status</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="">All</option>
                    <option value="1" <?= (string) ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>Active</option>
                    <option value="0" <?= (string) ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><?= icon('search') ?> Filter</button>
                <a href="<?= e(route('admin.blocks.index')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
    <p class="small text-secondary mb-0">
        Showing <?= e((string) $paginator->from()) ?>&ndash;<?= e((string) $paginator->to()) ?>
        of <?= e((string) $paginator->total()) ?> blocks
    </p>
    <?php if (can('blocks.manage')): ?>
        <a href="<?= e(route('admin.blocks.create')) ?>" class="btn btn-sm btn-primary"><?= icon('plus') ?> Create block</a>
    <?php endif; ?>
</div>

<div class="card shadow-sm">
    <?php if (can('blocks.manage')): ?>
    <div class="card-header d-flex gap-2 align-items-center flex-wrap justify-content-between">
        <form method="post" action="<?= e(route('admin.blocks.bulk')) ?>" id="bulk-form-blocks" class="d-flex gap-2 align-items-center flex-wrap" data-bulk-form data-bulk-item=".blkChk" data-bulk-label="#bulk-count-blocks">
            <?= csrf_field() ?>
            <select class="form-select form-select-sm" name="bulk_action" style="width:auto;min-width:12rem" data-bulk-action>
                <option value="">Bulk actions…</option>
                <option value="archive">Archive selected</option>
                <option value="activate">Set active</option>
                <option value="deactivate">Set inactive</option>
                <option value="delete">Delete permanently (if no dependencies)</option>
            </select>
            <button type="submit" class="btn btn-sm btn-outline-primary" data-bulk-apply disabled>Apply</button>
            <span class="small text-secondary" id="bulk-count-blocks">0 selected</span>
        </form>
    </div>
    <?php endif; ?>
    <?php if ($blocks === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No blocks match the current filters.</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <?php if (can('blocks.manage')): ?><th style="width:2.5rem"><input type="checkbox" class="form-check-input" aria-label="Select all blocks" data-bulk-select-all=".blkChk"></th><?php endif; ?>
                <th scope="col">Code</th>
                <th scope="col">Name</th>
                <th scope="col">Address</th>
                <th scope="col">Labs</th>
                <th scope="col">Sort</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($blocks as $row): ?>
                <tr>
                    <?php if (can('blocks.manage')): ?><td><input type="checkbox" class="form-check-input blkChk" name="ids[]" value="<?= e((string)$row['id']) ?>" form="bulk-form-blocks" aria-label="Select block <?= e((string)$row['code']) ?>"></td><?php endif; ?>
                    <td><code><?= e((string) $row['code']) ?></code></td>
                    <td>
                        <?php if (can('blocks.manage')): ?>
                            <a href="<?= e(route('admin.blocks.edit', ['id' => $row['id']])) ?>"><?= e((string) $row['name']) ?></a>
                        <?php else: ?>
                            <?= e((string) $row['name']) ?>
                        <?php endif; ?>
                        <?php if ((int) $row['is_active'] !== 1): ?>
                            <span class="badge text-bg-secondary ms-1">inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-secondary"><?= e((string) ($row['address'] ?? '—')) ?></td>
                    <td class="small text-nowrap">
                        <?= e((string) $row['active_lab_count']) ?> active / <?= e((string) $row['lab_count']) ?> total
                    </td>
                    <td class="small text-secondary"><?= e((string) $row['sort_order']) ?></td>
                    <td>
                        <span class="badge <?= (int) $row['is_active'] === 1 ? 'text-bg-success' : 'text-bg-secondary' ?>">
                            <?= (int) $row['is_active'] === 1 ? 'active' : 'inactive' ?>
                        </span>
                    </td>
                    <td class="text-end">
                        <?php if (can('blocks.manage')): ?>
                            <a href="<?= e(route('admin.blocks.edit', ['id' => $row['id']])) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                            <form method="post" action="<?= e(route('admin.blocks.archive', ['id' => $row['id']])) ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-warning" data-confirm="Archive this block? It will be hidden from active use. Blocks with labs cannot be archived.">Archive</button>
                            </form>
                            <form method="post" action="<?= e(route('admin.blocks.destroy', ['id' => $row['id']])) ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Permanently delete this block? If dependencies exist, deletion will be blocked and you will be told what must be removed/handled first.">Delete</button>
                            </form>
                            <?php if (can_any(['system.config', 'system.force_delete'])): ?>
                                <form method="post" action="<?= e(route('admin.blocks.force_destroy', ['id' => $row['id']])) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="FORCE DELETE block '<?= e((string) $row['code']) ?>'? This permanently removes the block, ALL of its labs, schedule links, requirements, inspections/answers and linked damage reports. This cannot be undone.">Force delete</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($blocks !== []): ?>
    <?= pagination($paginator, $queryString !== '' ? '?' . $queryString : '', 'Block list pages') ?>
<?php endif; ?>

<?php if (!empty($archived) && can('blocks.manage')): ?>
    <div class="card shadow-sm mt-4 border-secondary">
        <div class="card-body">
            <h2 class="h6 text-uppercase text-secondary">Archived blocks</h2>
            <ul class="list-unstyled mb-0">
                <?php foreach ($archived as $row): ?>
                    <li class="d-flex justify-content-between align-items-center py-1 border-bottom gap-2 flex-wrap">
                        <span><code><?= e((string) $row['code']) ?></code> &middot; <?= e((string) $row['name']) ?></span>
                        <div class="d-flex gap-1">
                            <form method="post" action="<?= e(route('admin.blocks.restore', ['id' => $row['id']])) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-success">Restore</button>
                            </form>
                            <form method="post" action="<?= e(route('admin.blocks.destroy', ['id' => $row['id']])) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Permanently delete this archived block? Deletion is dependency-checked and will explain blockers/prerequisites if not possible.">Delete permanently</button>
                            </form>
                            <?php if (can_any(['system.config', 'system.force_delete'])): ?>
                                <form method="post" action="<?= e(route('admin.blocks.force_destroy', ['id' => $row['id']])) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="FORCE DELETE archived block '<?= e((string) $row['code']) ?>' and ALL of its labs plus requirements, inspections/answers and linked damage reports? This cannot be undone.">Force delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>
