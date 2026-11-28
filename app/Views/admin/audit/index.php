<?php
/**
 * @var array<int,array<string,mixed>> $entries
 * @var \App\Support\Paginator $paginator
 * @var array<string,mixed> $filters
 * @var string $queryString
 * @var bool $canPurge
 * @var array<string,string> $purgeOptions
 */
?>

<?php if ($canPurge): ?>
    <div class="card border-danger shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex align-items-start gap-2 mb-3">
                <span class="text-danger"><?= icon('trash') ?></span>
                <div>
                    <h2 class="h6 text-uppercase text-danger mb-1">Audit log cleanup</h2>
                    <p class="small text-secondary mb-0">
                        Remove old audit entries to keep this page responsive. This cannot be undone;
                        the cleanup action itself remains in the trail.
                    </p>
                </div>
            </div>

            <form method="post" action="<?= e(route('admin.audit.purge')) ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-4">
                    <label for="purge_range" class="form-label small">Delete entries</label>
                    <select class="form-select form-select-sm" id="purge_range" name="range">
                        <?php foreach ($purgeOptions as $value => $label): ?>
                            <option value="<?= e($value) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-outline-danger"
                            data-confirm="Delete the selected audit entries? This cannot be undone."
                            data-confirm-title="Purge audit logs"
                            data-confirm-label="Delete entries">
                        <?= icon('trash') ?> Delete selected audit entries
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(route('admin.audit.index')) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="search" class="form-label small">Search</label>
                <input type="search" class="form-control form-control-sm" id="search" name="search"
                       value="<?= e((string) ($filters['search'] ?? '')) ?>" placeholder="Actor, summary or action">
            </div>
            <div class="col-md-2">
                <label for="action" class="form-label small">Action</label>
                <input type="text" class="form-control form-control-sm" id="action" name="action"
                       value="<?= e((string) ($filters['action'] ?? '')) ?>" placeholder="e.g. auth.login">
            </div>
            <div class="col-md-2">
                <label for="entity_type" class="form-label small">Entity</label>
                <select class="form-select form-select-sm" id="entity_type" name="entity_type">
                    <option value="">All</option>
                    <?php foreach (['user', 'role', 'settings', 'security'] as $type): ?>
                        <option value="<?= e($type) ?>" <?= ($filters['entity_type'] ?? '') === $type ? 'selected' : '' ?>>
                            <?= e(ucfirst($type)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="severity" class="form-label small">Severity</label>
                <select class="form-select form-select-sm" id="severity" name="severity">
                    <option value="">All</option>
                    <?php foreach (['info', 'notice', 'security'] as $severity): ?>
                        <option value="<?= e($severity) ?>" <?= ($filters['severity'] ?? '') === $severity ? 'selected' : '' ?>>
                            <?= e(ucfirst($severity)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <div class="row g-2">
                    <div class="col-6">
                        <label for="from" class="form-label small">From</label>
                        <input type="date" class="form-control form-control-sm" id="from" name="from"
                               value="<?= e((string) ($filters['from'] ?? '')) ?>">
                    </div>
                    <div class="col-6">
                        <label for="to" class="form-label small">To</label>
                        <input type="date" class="form-control form-control-sm" id="to" name="to"
                               value="<?= e((string) ($filters['to'] ?? '')) ?>">
                    </div>
                </div>
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="<?= e(route('admin.audit.index')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <?php if ($entries === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No audit entries match the current filters.</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th scope="col">When</th>
                <th scope="col">Actor</th>
                <th scope="col">Action</th>
                <th scope="col">Entity</th>
                <th scope="col">Severity</th>
                <th scope="col">Summary</th>
                <th scope="col" class="text-end">Details</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($entries as $entry): ?>
                <tr>
                    <td class="small text-nowrap"><?= e(format_datetime($entry['created_at'] ?? null)) ?></td>
                    <td class="small"><?= e((string) ($entry['actor_name'] ?? '—')) ?></td>
                    <td><code class="small"><?= e((string) ($entry['action'] ?? '')) ?></code></td>
                    <td class="small text-secondary">
                        <?= e((string) ($entry['entity_type'] ?? '—')) ?>
                        <?php if (!empty($entry['entity_id'])): ?>
                            #<?= e((string) $entry['entity_id']) ?>
                        <?php endif; ?>
                    </td>
                    <td><?= status_badge((string) ($entry['severity'] ?? 'info'), (string) ($entry['severity'] ?? 'info')) ?></td>
                    <td class="small"><?= e((string) ($entry['summary'] ?? '')) ?></td>
                    <td class="text-end">
                        <a href="<?= e(route('admin.audit.show', ['id' => $entry['id']])) ?>" class="btn btn-sm btn-outline-secondary">View</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($entries !== []): ?>
    <?= pagination($paginator, $queryString !== '' ? '?' . $queryString : '', 'Audit list pages') ?>
<?php endif; ?>
