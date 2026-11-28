<?php
/**
 * @var string $title
 * @var string $from
 * @var string $to
 * @var int $total
 * @var int $failed
 * @var int $damage
 * @var array<int,array<string,mixed>> $items
 * @var array<string,mixed> $filters
 */
$filters = $filters ?? [];
$exportQuery = report_export_query('weekly', $filters);
$shareViewQuery = $shareViewQuery ?? '';
$shareHref = route('reports.index') . ($shareViewQuery !== '' ? '?' . $shareViewQuery : '') . '#share';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h2 class="h5 mb-0"><?= e($title) ?></h2>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (can('reports.export')): ?>
          <a class="btn btn-outline-light btn-sm" href="<?= e(route('reports.export.csv') . '?' . $exportQuery) ?>">Export CSV</a>
          <a class="btn btn-outline-light btn-sm" href="<?= e(route('reports.export.pdf') . '?' . $exportQuery) ?>">Export PDF</a>
        <?php endif; ?>
        <?php if (can('reports.share') && can('reports.generate')): ?>
            <a class="btn btn-outline-info btn-sm" href="<?= e($shareHref) ?>">Share this view</a>
        <?php endif; ?>
        <a class="btn btn-outline-light btn-sm" href="<?= e(route('reports.index')) ?>">Back</a>
    </div>
</div>
<form method="post" action="<?= e(route('reports.apply_filters')) ?>" class="row g-2 mb-3">
    <?= csrf_field() ?>
    <input type="hidden" name="report_type" value="weekly">
    <div class="col-auto"><?= report_date_field('from', $from, 'From') ?></div>
    <div class="col-auto"><?= report_date_field('to', $to, 'To') ?></div>
    <div class="col-auto"><button class="btn btn-primary">Apply</button></div>
</form>
<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted">Total Inspections</div><div class="h4 mb-0"><?= e((string)$total) ?></div></div></div></div>
    <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted">Failed Inspections</div><div class="h4 mb-0"><?= e((string)$failed) ?></div></div></div></div>
    <div class="col-md-4"><div class="card"><div class="card-body"><div class="text-muted">Damage Reports</div><div class="h4 mb-0"><?= e((string)$damage) ?></div></div></div></div>
</div>
<?php if ($items === []): ?>
    <div class="card"><div class="card-body"><p class="text-secondary small mb-0">No data</p></div></div>
<?php else: ?>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-dark table-hover mb-0 align-middle">
                    <thead><tr><th>Reference</th><th>Date</th><th>Block</th><th>Lab</th><th>Inspector</th><th>Result</th><th>Failed</th><th>Submitted Late</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $i): ?>
                        <tr>
                            <td><?= e($i['reference_number']) ?></td>
                            <td><?= e($i['inspection_date']) ?></td>
                            <td><?= e($i['block_code']) ?></td>
                            <td><?= e($i['lab_code']) ?></td>
                            <td><?= e($i['inspector']) ?></td>
                            <td><?= e($i['result']) ?></td>
                            <td><?= e((string)$i['failed_count']) ?></td>
                            <td><?= (int) ($i['overdue_flag'] ?? 0) === 1 ? status_badge('overdue', 'Overdue') : '&mdash;' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?= isset($paginator) && $paginator instanceof \App\Support\Paginator ? pagination($paginator) : '' ?>
<?php endif; ?>
