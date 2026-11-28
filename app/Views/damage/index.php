<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $items
 * @var array<string,mixed> $filters
 * @var \App\Support\Paginator $paginator
 * @var string $queryString
 * @var array<string,int> $severitySummary
 */
$filters = $filters ?? [];
$queryString = $queryString ?? '';
$severitySummary = $severitySummary ?? ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
$severityTotal = array_sum($severitySummary);
?>
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <h2 class="h5 mb-0">Damage Reports</h2>
    <?php if (can('damage.report')): ?>
        <a href="<?= e(route('damage.create')) ?>" class="btn btn-primary">Report Damage</a>
    <?php endif; ?>
</div>

<?php if ($severityTotal > 0): ?>
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h3 class="h6 text-uppercase text-secondary mb-0">Open damage by severity</h3>
                <a href="<?= e(route('damage.index')) ?>" class="small text-decoration-none">Show all reports</a>
            </div>
            <div class="row g-2">
                <?php foreach (['critical', 'high', 'medium', 'low'] as $severity): ?>
                    <div class="col-6 col-lg-3">
                        <a class="card h-100 text-decoration-none damage-severity-card"
                           href="<?= e(route('damage.index') . '?' . http_build_query(['status' => 'open', 'severity' => $severity])) ?>">
                            <div class="card-body d-flex justify-content-between align-items-center gap-2">
                                <span><?= status_badge($severity) ?></span>
                                <span class="h5 mb-0"><?= e((string) ($severitySummary[$severity] ?? 0)) ?></span>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-sm-4">
                <label class="form-label small" for="damage-status">Status</label>
                <select id="damage-status" name="status" class="form-select form-select-sm">
                    <option value="">All statuses</option>
                    <option value="open" <?= ($filters['status'] ?? '') === 'open' ? 'selected' : '' ?>>Open (all active)</option>
                    <?php foreach (['reported', 'under_review', 'in_progress', 'resolved', 'closed'] as $status): ?>
                        <option value="<?= e($status) ?>" <?= ($filters['status'] ?? '') === $status ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $status))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-sm-4">
                <label class="form-label small" for="damage-severity">Severity</label>
                <select id="damage-severity" name="severity" class="form-select form-select-sm">
                    <option value="">All severities</option>
                    <?php foreach (['low', 'medium', 'high', 'critical'] as $severity): ?>
                        <option value="<?= e($severity) ?>" <?= ($filters['severity'] ?? '') === $severity ? 'selected' : '' ?>><?= e(ucfirst($severity)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-sm-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="<?= e(route('damage.index')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
    <p class="small text-secondary mb-0">
        Showing <?= e((string) $paginator->from()) ?>&ndash;<?= e((string) $paginator->to()) ?>
        of <?= e((string) $paginator->total()) ?> reports
    </p>
</div>

<?php if ($items === []): ?>
    <div class="card"><div class="card-body"><p class="text-secondary small mb-0">No damage reports.</p></div></div>
<?php else: ?>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-dark table-hover mb-0 align-middle">
                    <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Lab</th>
                        <th>Title</th>
                        <th>Severity</th>
                        <th>Status</th>
                        <th>Reporter</th>
                        <th>Reported</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= e($item['reference_number']) ?></td>
                            <td><?= e($item['block_code'] . ' / ' . $item['lab_code']) ?></td>
                            <td><?= e($item['title']) ?></td>
                            <td><span class="badge bg-<?= $item['severity'] === 'critical' ? 'danger' : ($item['severity'] === 'high' ? 'warning' : 'secondary') ?>"><?= e($item['severity']) ?></span></td>
                            <td><span class="badge bg-<?= ($item['status'] ?? '') === 'resolved' ? 'success' : (($item['status'] ?? '') === 'closed' ? 'secondary' : 'info') ?>"><?= e($item['status']) ?></span></td>
                            <td><?= e($item['reporter'] ?? '') ?></td>
                            <td><?= e($item['reported_at']) ?></td>
                            <td class="text-end"><a class="btn btn-outline-light btn-sm" href="<?= e(route('damage.show', ['id' => $item['id']])) ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?= pagination($paginator, $queryString !== '' ? '?' . $queryString : '', 'Damage report pages') ?>
<?php endif; ?>
