<?php
/**
 * @var array<string,mixed> $metrics
 * @var array<string,mixed> $charts
 * @var array<int,array<string,mixed>> $shares
 */
$passRate = $metrics['pass_rate_30d'] ?? null;
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0">Overview</h1>
    </div>
    <a href="<?= e(route('reports.index')) ?>" class="btn btn-outline-light btn-sm">All shared reports</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm h-100"><div class="card-body">
            <p class="text-uppercase small text-secondary mb-1">Active blocks</p>
            <p class="h4 mb-0"><?= e((string) ($metrics['active_blocks'] ?? 0)) ?></p>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm h-100"><div class="card-body">
            <p class="text-uppercase small text-secondary mb-1">Active labs</p>
            <p class="h4 mb-0"><?= e((string) ($metrics['active_labs'] ?? 0)) ?></p>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm h-100"><div class="card-body">
            <p class="text-uppercase small text-secondary mb-1">Open requirements</p>
            <p class="h4 mb-0"><?= e((string) ($metrics['open_requirements'] ?? 0)) ?></p>
            <p class="small text-secondary mb-0">Includes overdue work</p>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm h-100"><div class="card-body">
            <p class="text-uppercase small text-secondary mb-1">Pass rate · 30 days</p>
            <p class="h4 mb-0"><?= $passRate === null ? '—' : e((string) $passRate) . '%' ?></p>
            <p class="small text-secondary mb-0">Submitted inspections</p>
        </div></div>
    </div>
</div>

<?= \App\Support\View::partial('dashboard.charts', [
    'charts'  => $charts,
    'heading' => 'Dashboard analytics',
]) ?>

<div class="card shadow-sm mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 mb-0">Reports shared by Manager IT</h2>
            <p class="small text-secondary mb-0">Active shares only. Downloads use the filters frozen when each share was created.</p>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if ($shares === []): ?>
            <p class="small text-secondary mb-0 p-3">No active reports have been shared with you by Manager IT yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th scope="col">Ref</th>
                        <th scope="col">Report</th>
                        <th scope="col">Shared by</th>
                        <th scope="col">Shared on</th>
                        <th scope="col">Expires</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($shares as $share): ?>
                        <?php $shareId = (int) ($share['id'] ?? 0); ?>
                        <tr>
                            <td class="small text-nowrap"><?= e((string) ($share['reference_code'] ?? ('#' . $shareId))) ?></td>
                            <td><?= e((string) ($share['title'] ?? $share['report_type'] ?? 'Shared report')) ?></td>
                            <td class="small"><?= e((string) ($share['shared_by_name'] ?? 'Manager IT')) ?></td>
                            <td class="small text-nowrap"><?= e(format_datetime($share['created_at'] ?? null, 'd/m/Y')) ?></td>
                            <td class="small text-nowrap"><?= empty($share['expires_at']) ? 'Never' : e(format_datetime($share['expires_at'], 'd/m/Y')) ?></td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center justify-content-end">
                                    <a class="btn btn-outline-info btn-sm" title="View shared report" aria-label="View shared report"
                                       href="<?= e(route('reports.share.view', ['id' => $shareId])) ?>"><?= icon('eye') ?></a>
                                    <a class="btn btn-outline-light btn-sm" href="<?= e(route('reports.share.export_pdf', ['id' => $shareId])) ?>">Download PDF</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
