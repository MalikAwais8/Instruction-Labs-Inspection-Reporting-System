<?php
/** @var string $title @var array $share @var array $headers @var array $rows @var array $filters @var array $recipients @var string $filterText @var \App\Support\Paginator $paginator */
$filters = $filters ?? [];
$recipients = $recipients ?? [];
$filterText = (string) ($filterText ?? '');
$active = empty($share['revoked_at']) && (empty($share['expires_at']) || strtotime((string)$share['expires_at']) > time());
$shareId = (int) ($share['id'] ?? 0);
$exportQuery = report_export_query((string) ($share['report_type'] ?? 'weekly'), ['share_id' => $shareId]);
$sharePdfUrl = route('reports.share.export_pdf', ['id' => $shareId]);
$canViewReports = can('reports.view');
$canExportReports = can('reports.export');
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h2 class="h5 mb-0"><?= e($title) ?></h2>
  <div class="d-flex flex-column align-items-end gap-1">
    <div class="d-flex gap-2 flex-wrap">
      <a class="btn btn-light btn-sm" href="<?= e($sharePdfUrl) ?>">Download PDF</a>
      <?php if ($canExportReports): ?>
        <a class="btn btn-outline-light btn-sm" href="<?= e(route('reports.export.csv') . '?' . $exportQuery) ?>">Export CSV</a>
      <?php endif; ?>
      <?php if ($canViewReports): ?>
        <a class="btn btn-outline-light btn-sm" href="<?= e(route('reports.index')) ?>">Back to Reports</a>
      <?php else: ?>
        <a class="btn btn-outline-light btn-sm" href="<?= e(route('dashboard.index')) ?>">Back to Dashboard</a>
      <?php endif; ?>
    </div>
    <span class="small text-muted">The PDF uses the filters frozen when this share was created.</span>
  </div>
</div>
<div class="card mb-3"><div class="card-body">
  <div class="row g-2 small">
    <div class="col-md-3"><span class="text-muted">Reference:</span> <?= e($share['reference_code'] ?? '') ?></div>
    <div class="col-md-3"><span class="text-muted">Type:</span> <?= e($share['report_type'] ?? '') ?></div>
    <div class="col-md-3"><span class="text-muted">Expires:</span> <?= e(empty($share['expires_at']) ? '-' : format_datetime($share['expires_at'], 'M j, Y H:i')) ?></div>
    <div class="col-md-3"><span class="text-muted">Status:</span> <span class="badge bg-<?= $active ? 'success' : 'secondary' ?>"><?= $active ? 'active' : (!empty($share['revoked_at']) ? 'revoked' : 'expired') ?></span></div>
    <div class="col-12"><span class="text-muted">Filters:</span> <?= e($filterText) ?></div>
  </div>
</div></div>
<?php if ($rows === []): ?>
<div class="card"><div class="card-body"><p class="text-secondary small mb-0">No data for this shared report</p></div></div>
<?php else: ?>
<div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-dark table-hover mb-0 align-middle">
<thead><tr><?php foreach ($headers as $h): ?><th><?= e((string)$h) ?></th><?php endforeach; ?></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?><tr><?php foreach ($r as $c): ?><td><?= e((string)$c) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div></div></div>
<?= pagination($paginator, '', 'Shared report pages') ?>
<?php endif; ?>
