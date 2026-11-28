<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $shares
 * @var array<int,array<string,mixed>> $generations
 * @var array<int,array<string,mixed>> $recipients
 * @var array<int,array<string,mixed>> $blocks
 * @var array<int,array<string,mixed>> $labs
 * @var array<int,array<string,mixed>> $executives
 * @var array<string,string> $shareDefaults
 * @var bool $isExecutiveScoped
 * @var \App\Support\Paginator $sharePaginator
 * @var \App\Support\Paginator $generationPaginator
 */
$generations = $generations ?? [];
$recipients = $recipients ?? [];
$blocks = $blocks ?? [];
$labs = $labs ?? [];
$executives = $executives ?? [];
$shareDefaults = $shareDefaults ?? [];
$isExecutiveScoped = (bool) ($isExecutiveScoped ?? false);
$currentUserId = (int) ($currentUserId ?? \App\Services\PermissionService::currentUser()['id'] ?? 0);
$canGenerate = $canGenerate ?? can('reports.generate');
$canExport = $canExport ?? can('reports.export');
$canShare = $canShare ?? (can('reports.share') && can('reports.generate'));
$canDeleteOwn = $canDeleteOwn ?? can('reports.delete_own');
$canDeleteAny = $canDeleteAny ?? can('reports.delete_any');
$shareType = (string) ($shareDefaults['report_type'] ?? 'weekly');
$expiresHours = (string) ($shareDefaults['expires_hours'] ?? '168');
$shareSelected = static function (string $key, string $value) use ($shareDefaults): string {
    return (string) ($shareDefaults[$key] ?? '') === $value ? ' selected' : '';
};
$reports = [
  ['type'=>'weekly','name'=>'Weekly Inspection Summary','desc'=>'Inspections, pass/fail totals and activity for a period.','route'=>'reports.weekly'],
  ['type'=>'damage','name'=>'Damage & Maintenance','desc'=>'Damage reports by severity/status and lab.','route'=>'reports.damage'],
  ['type'=>'block','name'=>'Block-wise Report','desc'=>'Inspection totals and failures grouped by block.','route'=>'reports.block'],
  ['type'=>'lab_history','name'=>'Lab Inspection History','desc'=>'Inspection history across labs with filters.','route'=>'reports.lab_history'],
  ['type'=>'compliance','name'=>'Executive Compliance','desc'=>'Assigned vs submitted/overdue/missed by executive.','route'=>'reports.compliance'],
  ['type'=>'outstanding','name'=>'Outstanding / Overdue / Missed','desc'=>'Live pending, overdue, missed and reinspection requirements.','route'=>'reports.outstanding'],
  ['type'=>'failures','name'=>'Checklist Failure Analysis','desc'=>'Most frequently failed checklist items.','route'=>'reports.failures'],
  ['type'=>'quick_assets','name'=>'Quick Inspection Faults','desc'=>'Faulty PCs and unavailable multimedia reported through quick checks.','route'=>'reports.quick_assets'],
];
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h2 class="h5 mb-0">Reports</h2>
</div>
<?php if ($canGenerate || $canExport): ?>
<div class="row g-3 mb-4">
  <?php foreach ($reports as $r): ?>
    <div class="col-md-6 col-lg-4">
      <div class="card h-100"><div class="card-body">
        <h5 class="card-title"><?= e($r['name']) ?></h5>
        <p class="card-text text-muted"><?= e($r['desc']) ?></p>
        <div class="d-flex gap-2 flex-wrap">
          <?php if ($canGenerate): ?>
            <a href="<?= e(route($r['route'])) ?>" class="btn btn-primary btn-sm">View</a>
          <?php endif; ?>
          <?php if ($canExport): ?>
            <a href="<?= e(route('reports.export.csv') . '?' . report_export_query($r['type'], [])) ?>" class="btn btn-outline-light btn-sm">CSV</a>
            <a href="<?= e(route('reports.export.pdf') . '?' . report_export_query($r['type'], [])) ?>" class="btn btn-outline-light btn-sm">PDF</a>
          <?php endif; ?>
          <?php if ($canShare): ?>
            <a href="<?= e(route('reports.index') . '#share') ?>" class="btn btn-outline-info btn-sm">Share</a>
          <?php endif; ?>
        </div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($canShare): ?>
<div class="card mb-3" id="share">
  <div class="card-header">Create Secure Share (authenticated)</div>
  <div class="card-body">
    <form method="post" action="<?= e(route('reports.share')) ?>" class="row g-3 align-items-end share-form-grid">
      <?= csrf_field() ?>
      <div class="col-12 col-md-3"><label class="form-label small" for="share-report-type">Report</label><select class="form-select" id="share-report-type" name="report_type">
        <?php foreach ($reports as $r): ?><option value="<?= e($r['type']) ?>"<?= $shareSelected('report_type', $r['type']) ?>><?= e($r['name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="report-date-from">From</label><?= report_date_field('from', $shareDefaults['from'] ?? '', 'From') ?></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="report-date-to">To</label><?= report_date_field('to', $shareDefaults['to'] ?? '', 'To') ?></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="share-expires">Expires after</label><select class="form-select" id="share-expires" name="expires_hours">
        <?php foreach (['1' => '1 hour', '24' => '1 day', '72' => '3 days', '168' => '7 days', '720' => '30 days', '0' => 'Never'] as $hours => $label): ?>
          <option value="<?= e($hours) ?>"<?= $expiresHours === (string) $hours ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select></div>
      <div class="col-6 col-md-3"><label class="form-label small" for="share-block">Block</label><select class="form-select" id="share-block" name="block_id">
        <option value=""><?= $isExecutiveScoped ? 'All assigned blocks' : 'All blocks' ?></option>
        <?php foreach ($blocks as $b): ?><option value="<?= e((string)$b['id']) ?>"<?= $shareSelected('block_id', (string)$b['id']) ?>><?= e($b['code'] . ' - ' . $b['name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="col-12 col-md-3"><label class="form-label small" for="share-lab">Lab</label><select class="form-select" id="share-lab" name="lab_id">
        <option value=""><?= $isExecutiveScoped ? 'All assigned labs' : 'All labs' ?></option>
        <?php foreach ($labs as $l): ?><option value="<?= e((string)$l['id']) ?>"<?= $shareSelected('lab_id', (string)$l['id']) ?>><?= e($l['code'] . ' - ' . $l['name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="col-12 col-md-3"><label class="form-label small" for="share-exec">Executive<?= $isExecutiveScoped ? ' (you only)' : '' ?></label><select class="form-select" id="share-exec" name="exec_id">
        <?php if (!$isExecutiveScoped): ?><option value="">All executives</option><?php endif; ?>
        <?php foreach ($executives as $x): ?><option value="<?= e((string)$x['id']) ?>"<?= $shareSelected('exec_id', (string)$x['id']) ?>><?= e($x['full_name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="col-6 col-md-3"><label class="form-label small" for="share-status">Status</label><select class="form-select" id="share-status" name="status">
        <option value="">Any status</option>
        <?php foreach (['pending','submitted','overdue','missed','reinspection_required','reported','under_review','in_progress','resolved','closed'] as $status): ?>
          <option value="<?= e($status) ?>"<?= $shareSelected('status', $status) ?>><?= e(ucwords(str_replace('_', ' ', $status))) ?></option>
        <?php endforeach; ?>
      </select></div>
      <div class="col-6 col-md-3"><label class="form-label small" for="share-result">Result</label><select class="form-select" id="share-result" name="result">
        <option value="">Any result</option>
        <?php foreach (['pass','fail'] as $result): ?>
          <option value="<?= e($result) ?>"<?= $shareSelected('result', $result) ?>><?= e(ucfirst($result)) ?></option>
        <?php endforeach; ?>
      </select></div>
      <div class="col-12 col-lg-8 recipient-picker" id="recipient-picker" data-search-url="<?= e(route('reports.recipients.search')) ?>">
        <label class="form-label small" for="recipient-search">Recipients</label>
        <div class="input-group input-group-sm recipient-search">
          <span class="input-group-text"><?= icon('search') ?></span>
          <input type="text" class="form-control" id="recipient-search" placeholder="Search by name or email…" autocomplete="off" aria-controls="recipient-results">
        </div>
        <div id="recipient-results" class="list-group d-none recipient-results" role="listbox"></div>
        <div id="recipient-selected" class="d-flex flex-wrap gap-1 mt-2 recipient-selected"></div>
        <div id="recipient-required" class="text-danger small mt-1 d-none">Select at least one recipient.</div>
      </div>
      <div class="col-12 col-lg-4 d-flex align-items-end justify-content-lg-end">
        <button class="btn btn-primary btn-sm" id="create-share" type="submit"><?= icon('shield') ?> Create Share</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$canBulkDeleteShares = $canDeleteAny || $canDeleteOwn;
$canBulkDeleteGenerations = $canDeleteAny || $canDeleteOwn;
?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
        <span>Report Shares</span>
        <?php if ($canBulkDeleteShares): ?>
          <button type="submit" form="bulk-shares-form" class="btn btn-danger btn-sm" data-report-bulk-submit="bulk-shares-form" data-confirm="Delete the selected report shares? Recipients will lose access immediately." disabled><?= icon('trash') ?> Delete selected <span id="shares-bulk-count" class="small">(0)</span></button>
        <?php endif; ?>
      </div>
      <?php if ($shares === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No shares</p></div>
      <?php else: ?>
      <div class="card-body p-0">
        <?php if ($canBulkDeleteShares): ?>
        <form id="bulk-shares-form" method="post" action="<?= e(route('reports.share.bulk_delete')) ?>" data-report-bulk data-report-bulk-item=".report-share-select" data-report-bulk-label="#shares-bulk-count" data-report-bulk-submit="bulk-shares-form"><?= csrf_field() ?></form>
        <?php endif; ?>
        <div class="table-responsive"><table class="table table-dark table-hover mb-0 align-middle">
          <thead><tr>
            <?php if ($canBulkDeleteShares): ?><th style="width:1%"><input type="checkbox" class="form-check-input" data-report-select-all=".report-share-select" aria-label="Select all report shares"></th><?php endif; ?>
            <th>Ref</th><th>Type</th><th>Shared By</th><th>Recipients</th><th>Expires</th><th>Status</th><th class="text-end">Actions</th>
          </tr></thead>
          <tbody>
          <?php foreach ($shares as $s): $active = empty($s['revoked_at']) && (empty($s['expires_at']) || strtotime((string)$s['expires_at']) > time()); ?>
            <?php $canDeleteShare = $canDeleteAny || ($canDeleteOwn && (int)($s['created_by'] ?? 0) === $currentUserId); ?>
            <tr>
              <?php if ($canBulkDeleteShares): ?><td><?php if ($canDeleteShare): ?><input type="checkbox" class="form-check-input report-share-select" form="bulk-shares-form" name="ids[]" value="<?= (int)$s['id'] ?>" aria-label="Select share <?= e($s['reference_code'] ?? ('#' . $s['id'])) ?>"><?php else: ?><input type="checkbox" class="form-check-input" disabled aria-label="This share belongs to another user"><?php endif; ?></td><?php endif; ?>
              <td><?= e($s['reference_code'] ?? ('#'.$s['id'])) ?></td>
              <td><?= e($s['report_type']) ?></td>
              <td><?= e($s['shared_by_name']) ?></td>
              <td>
                <?php if (empty($s['recipients'])): ?>
                  <span class="badge bg-danger" title="No recipients can open this share">none</span>
                <?php else: ?>
                  <span class="small"><?= e($s['recipients']) ?></span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap"><?= e(empty($s['expires_at']) ? 'Never' : format_datetime($s['expires_at'], 'M j, Y H:i')) ?></td>
              <td><span class="badge bg-<?= $active ? 'success' : 'secondary' ?>"><?= $active ? 'active' : (!empty($s['revoked_at']) ? 'revoked' : 'expired') ?></span></td>
              <td class="text-end text-nowrap">
                <div class="d-inline-flex gap-1 align-items-center justify-content-end">
                  <a class="btn btn-outline-info btn-sm" title="View shared report" aria-label="View shared report" href="<?= e(route('reports.share.view', ['id'=>$s['id']])) ?>"><?= icon('eye') ?></a>
                  <?php if ($active && can('reports.view_shared')): ?>
                    <a class="btn btn-outline-light btn-sm" title="Download shared report PDF" aria-label="Download shared report PDF" href="<?= e(route('reports.share.export_pdf', ['id'=>$s['id']])) ?>">PDF</a>
                  <?php endif; ?>
                  <?php if (empty($s['revoked_at']) && (can('reports.manage_shares') || can('reports.share') || (int)($s['created_by'] ?? 0) === $currentUserId)): ?>
                    <form method="post" action="<?= e(route('reports.share.revoke', ['id' => $s['id']])) ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-outline-warning btn-sm" title="Revoke access" aria-label="Revoke access" data-confirm="Revoke access to this share?"><?= icon('eye-slash') ?></button></form>
                  <?php endif; ?>
                  <?php if ($canDeleteShare): ?>
                    <form method="post" action="<?= e(route('reports.share.delete', ['id' => $s['id']])) ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-danger btn-sm" title="Delete share" aria-label="Delete share" data-confirm="Delete this report share? Recipients will lose access immediately."><?= icon('trash') ?></button></form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <?php endif; ?>
    </div>
    <?php if ($shares !== []): ?><?= pagination($sharePaginator, '', 'Report share pages', 'share_page') ?><?php endif; ?>
  </div>
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
        <span>Report Generation History</span>
        <?php if ($canBulkDeleteGenerations): ?>
          <button type="submit" form="bulk-generations-form" class="btn btn-danger btn-sm" data-report-bulk-submit="bulk-generations-form" data-confirm="Delete the selected generated reports? All shares created from them will be revoked." disabled><?= icon('trash') ?> Delete selected <span id="generations-bulk-count" class="small">(0)</span></button>
        <?php endif; ?>
      </div>
      <?php if ($generations === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No generation history yet — generate a CSV/PDF export or create a share to add an entry.</p></div>
      <?php else: ?>
      <div class="card-body p-0">
        <?php if ($canBulkDeleteGenerations): ?>
        <form id="bulk-generations-form" method="post" action="<?= e(route('reports.generation.bulk_delete')) ?>" data-report-bulk data-report-bulk-item=".report-generation-select" data-report-bulk-label="#generations-bulk-count" data-report-bulk-submit="bulk-generations-form"><?= csrf_field() ?></form>
        <?php endif; ?>
        <div class="table-responsive"><table class="table table-dark table-hover mb-0 align-middle">
          <thead><tr>
            <?php if ($canBulkDeleteGenerations): ?><th style="width:1%"><input type="checkbox" class="form-check-input" data-report-select-all=".report-generation-select" aria-label="Select all generated reports"></th><?php endif; ?>
            <th>When</th><th>Report</th><th>Format</th><th>Rows</th><th>By</th><th class="text-end">Actions</th>
          </tr></thead>
          <tbody>
          <?php foreach ($generations as $g): ?>
            <?php $canDeleteGeneration = $canDeleteAny || ($canDeleteOwn && (int)($g['generated_by'] ?? 0) === $currentUserId); ?>
            <tr>
              <?php if ($canBulkDeleteGenerations): ?><td><?php if ($canDeleteGeneration): ?><input type="checkbox" class="form-check-input report-generation-select" form="bulk-generations-form" name="ids[]" value="<?= (int)$g['id'] ?>" aria-label="Select generated report <?= e($g['title'] ?? $g['report_type']) ?>"><?php else: ?><input type="checkbox" class="form-check-input" disabled aria-label="This report belongs to another user"><?php endif; ?></td><?php endif; ?>
              <td class="text-nowrap"><?= e(format_datetime($g['generated_at'] ?? null, 'M j, Y H:i')) ?></td>
              <td><?= e($g['title'] ?? $g['report_type']) ?></td>
              <td><?= e(($g['format'] ?? '') === 'share' ? 'Shared snapshot' : ($g['format'] ?? '-')) ?></td>
              <td><?= e((string)$g['row_count']) ?></td>
              <td><?= e($g['generated_by_name'] ?? '') ?></td>
              <td class="text-end text-nowrap">
                <div class="d-inline-flex gap-1 align-items-center justify-content-end">
                  <?php if ($canDeleteGeneration): ?>
                    <form method="post" action="<?= e(route('reports.generation.delete', ['id' => $g['id']])) ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-danger btn-sm" title="Delete generated report" aria-label="Delete generated report" data-confirm="Delete this generated report? All shares created from it will be revoked."><?= icon('trash') ?></button></form>
                  <?php else: ?>
                    <span class="text-muted small">-</span>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <?php endif; ?>
    </div>
    <?php if ($generations !== []): ?><?= pagination($generationPaginator, '', 'Report generation pages', 'generation_page') ?><?php endif; ?>
  </div>
</div>
