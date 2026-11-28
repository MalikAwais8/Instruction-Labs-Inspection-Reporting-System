<?php
/**
 * @var array<int,array<string,mixed>> $templates
 * @var array<string,mixed> $paginator
 * @var array<string,mixed> $filters
 * @var string $queryString
 */
?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(route('admin.checklists.index')) ?>" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="search" class="form-label small">Search</label>
                <input type="search" class="form-control form-control-sm" id="search" name="search"
                       value="<?= e((string) ($filters['search'] ?? '')) ?>" placeholder="Code, name or description">
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small">Status</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="">All</option>
                    <?php foreach (['draft', 'active', 'retired'] as $status): ?>
                        <option value="<?= e($status) ?>" <?= (string) ($filters['status'] ?? '') === $status ? 'selected' : '' ?>>
                            <?= e(ucfirst($status)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><?= icon('search') ?> Filter</button>
                <a href="<?= e(route('admin.checklists.index')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
    <p class="small text-secondary mb-0">
        Showing <?= e((string) $paginator->from()) ?>&ndash;<?= e((string) $paginator->to()) ?>
        of <?= e((string) $paginator->total()) ?> template versions
    </p>
    <?php if (can('checklists.manage')): ?>
        <a href="<?= e(route('admin.checklists.create')) ?>" class="btn btn-sm btn-primary"><?= icon('plus') ?> Create template</a>
    <?php endif; ?>
</div>

<div class="card shadow-sm">
    <?php if (can('checklists.manage')): ?>
    <div class="card-header d-flex gap-2 align-items-center flex-wrap justify-content-between">
        <form method="post" action="<?= e(route('admin.checklists.bulk')) ?>" id="bulk-form-checklists" class="d-flex gap-2 align-items-center flex-wrap" data-bulk-form data-bulk-item=".chkTpl" data-bulk-label="#bulk-count-checklists">
            <?= csrf_field() ?>
            <select class="form-select form-select-sm" name="bulk_action" style="width:auto;min-width:12rem" data-bulk-action>
                <option value="">Bulk actions…</option>
                <option value="retire">Retire selected (active)</option>
                <option value="delete_drafts">Delete selected (drafts/retired, if not in use)</option>
            </select>
            <button type="submit" class="btn btn-sm btn-outline-primary" data-bulk-apply disabled>Apply</button>
            <span class="small text-secondary" id="bulk-count-checklists">0 selected</span>
        </form>
    </div>
    <?php endif; ?>
    <?php if ($templates === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No checklist templates match the current filters.</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <?php if (can('checklists.manage')): ?><th style="width:2.5rem"><input type="checkbox" class="form-check-input" aria-label="Select all templates" data-bulk-select-all=".chkTpl"></th><?php endif; ?>
                <th scope="col">Code</th>
                <th scope="col">Version</th>
                <th scope="col">Name</th>
                <th scope="col">Items</th>
                <th scope="col">Status</th>
                <th scope="col">Activated</th>
                <th scope="col" class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($templates as $row): ?>
                <?php
                $statusClass = [
                    'draft'   => 'text-bg-secondary',
                    'active'  => 'text-bg-success',
                    'retired' => 'text-bg-dark border',
                ][$row['status']] ?? 'text-bg-secondary';
                ?>
                <tr>
                    <?php if (can('checklists.manage')): ?><td><input type="checkbox" class="form-check-input chkTpl" name="ids[]" value="<?= e((string)$row['id']) ?>" form="bulk-form-checklists" aria-label="Select template <?= e((string)$row['code']) ?> v<?= e((string)$row['version']) ?>"></td><?php endif; ?>
                    <td><code><?= e((string) $row['code']) ?></code></td>
                    <td>v<?= e((string) $row['version']) ?></td>
                    <td>
                        <a href="<?= e(route('admin.checklists.show', ['id' => $row['id']])) ?>"><?= e((string) $row['name']) ?></a>
                        <?php if ((int) $row['is_system'] === 1): ?>
                            <span class="badge text-bg-info ms-1">system</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-secondary"><?= e((string) $row['item_count']) ?></td>
                    <td><span class="badge <?= e($statusClass) ?>"><?= e((string) $row['status']) ?></span></td>
                    <td class="small text-secondary text-nowrap"><?= e(format_datetime($row['activated_at'] ?? null)) ?></td>
                    <td class="text-end">
                        <a href="<?= e(route('admin.checklists.show', ['id' => $row['id']])) ?>" class="btn btn-sm btn-outline-secondary">Open</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($templates !== []): ?>
    <?= pagination($paginator, $queryString !== '' ? '?' . $queryString : '', 'Template list pages') ?>
<?php endif; ?>
