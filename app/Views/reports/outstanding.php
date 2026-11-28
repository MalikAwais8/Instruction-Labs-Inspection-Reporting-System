<?php
/** @var string $title @var array $items @var array $filters */
$filters = $filters ?? [];
$exportQuery = report_export_query('outstanding', $filters);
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
<?php if ($items === []): ?>
<div class="card"><div class="card-body"><p class="text-secondary small mb-0">No outstanding items</p></div></div>
<?php else: ?>
<div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-dark table-hover mb-0 align-middle">
<thead><tr><th>Period</th><th>Block</th><th>Lab</th><th>Assigned Exec</th><th>Due</th><th>Status</th></tr></thead>
<tbody>
<?php foreach ($items as $i): ?>
<tr><td><?= e($i['period_label']) ?></td><td><?= e($i['block_code']) ?></td><td><?= e($i['lab_code']) ?> - <?= e($i['lab_name']) ?></td><td><?= e($i['exec_name'] ?? 'Unassigned') ?></td><td class="text-nowrap small" title="<?= e(format_datetime($i['due_at'] ?? null, 'M j, Y H:i')) ?>"><?= e(format_datetime($i['due_at'] ?? null, 'M j, H:i')) ?></td><td><?= status_badge((string) $i['status']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div></div>
<?= isset($paginator) && $paginator instanceof \App\Support\Paginator ? pagination($paginator) : '' ?>
<?php endif; ?>
