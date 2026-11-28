<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $items
 * @var array<int,array<string,mixed>> $requirements
 * @var array<string,mixed> $filters
 * @var array<int,array<string,mixed>> $blocks
 * @var array<int,array<string,mixed>> $labs
 * @var array<int,array<string,mixed>> $users
 * @var int $total
 * @var int $page
 * @var int $perPage
 * @var \App\Support\Paginator $itemsPaginator
 * @var \App\Support\Paginator $requirementsPaginator
 * @var string $queryString
 */
$requirements = $requirements ?? [];
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h2 class="h5 mb-0">Inspection Register</h2>
    <div class="text-muted small"><?= e((string)$total) ?> inspection records</div>
</div>
<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2"><label class="form-label small">From</label><input type="date" class="form-control" name="from" value="<?= e($filters['from']) ?>"></div>
            <div class="col-md-2"><label class="form-label small">To</label><input type="date" class="form-control" name="to" value="<?= e($filters['to']) ?>"></div>
            <div class="col-md-2"><label class="form-label small">Block</label><select class="form-select" name="block_id"><option value="">All</option><?php foreach ($blocks as $b): ?><option value="<?= e((string)$b['id']) ?>" <?= ($filters['block_id'] ?? '')==(string)$b['id']?'selected':'' ?>><?= e($b['code']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><label class="form-label small">Lab</label><select class="form-select" name="lab_id"><option value="">All</option><?php foreach ($labs as $l): ?><option value="<?= e((string)$l['id']) ?>" <?= ($filters['lab_id'] ?? '')==(string)$l['id']?'selected':'' ?>><?= e($l['code']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><label class="form-label small">Inspector/Exec</label><select class="form-select" name="exec_id"><option value="">All</option><?php foreach ($users as $u): ?><option value="<?= e((string)$u['id']) ?>" <?= ($filters['exec_id'] ?? '')==(string)$u['id']?'selected':'' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-1"><label class="form-label small">Result</label><select class="form-select" name="result"><option value="">All</option><option value="pass" <?= ($filters['result'] ?? '')==='pass'?'selected':'' ?>>Pass</option><option value="fail" <?= ($filters['result'] ?? '')==='fail'?'selected':'' ?>>Fail</option></select></div>
            <div class="col-md-1"><label class="form-label small">Req Status</label><select class="form-select" name="req_status"><option value="">Open</option><option value="pending" <?= ($filters['req_status'] ?? '')==='pending'?'selected':'' ?>>Pending</option><option value="overdue" <?= ($filters['req_status'] ?? '')==='overdue'?'selected':'' ?>>Overdue</option><option value="missed" <?= ($filters['req_status'] ?? '')==='missed'?'selected':'' ?>>Missed</option><option value="reinspection_required" <?= ($filters['req_status'] ?? '')==='reinspection_required'?'selected':'' ?>>Reinspection</option></select></div>
            <div class="col-12"><button class="btn btn-primary btn-sm">Filter</button> <a class="btn btn-outline-light btn-sm" href="<?= e(route('admin.inspections.index')) ?>">Reset</a></div>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Outstanding &amp; Live Requirements</div>
    <?php if ($requirements === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No outstanding requirements for selected filters.</p></div>
    <?php else: ?>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-dark table-hover mb-0 align-middle">
                <thead><tr><th>Period</th><th>Block</th><th>Lab</th><th>Assigned Exec</th><th>Due</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($requirements as $r): ?>
                    <?php
                    $dueRaw = (string) ($r['due_at'] ?? '');
                    $dueDisplay = $dueRaw !== '' ? format_datetime($dueRaw, 'Y-m-d H:i') : '-';
                    ?>
                    <tr>
                        <td><?= e($r['period_label'] ?? '-') ?></td>
                        <td><?= e($r['block_code'] ?? '') ?></td>
                        <td><?= e($r['lab_code'] ?? '') ?></td>
                        <td><?= e($r['exec_name'] ?? '-') ?></td>
                        <td><?= e($dueDisplay) ?></td>
                        <td><span class="badge bg-<?= in_array($r['status'] ?? '', ['overdue','missed'], true) ? 'danger' : (($r['status'] ?? '') === 'reinspection_required' ? 'info' : 'warning') ?>"><?= e($r['status'] ?? '') ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php if ($requirements !== []): ?>
    <?= pagination($requirementsPaginator, $queryString !== '' ? '?' . $queryString : '', 'Requirement pages', 'requirements_page') ?>
<?php endif; ?>

<div class="card">
    <div class="card-header">Inspection History</div>
    <?php if ($items === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No inspections found</p></div>
    <?php else: ?>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-dark table-hover mb-0 align-middle">
                <thead>
                <tr>
                    <th>Reference</th>
                    <th>Date</th>
                    <th>Block</th>
                    <th>Lab</th>
                    <th>Inspector</th>
                    <th>Result</th>
                    <th>Failed</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $i): ?>
                    <tr>
                        <td><?= e($i['reference_number']) ?></td>
                        <td><?= e($i['inspection_date']) ?></td>
                        <td><?= e($i['block_code']) ?></td>
                        <td><?= e($i['lab_code']) ?></td>
                        <td><?= e($i['inspector_name']) ?></td>
                        <td>
                            <span class="badge bg-<?= $i['result']==='pass'?'success':($i['result']==='fail'?'danger':'warning') ?>"><?= e($i['result']) ?></span>
                            <?= submitted_late_badge($i['overdue_flag'] ?? 0) ?>
                            <?php if (!empty($i['is_superseded'])): ?><span class="badge bg-secondary ms-1">superseded</span><?php endif; ?>
                        </td>
                        <td><?= e((string)$i['failed_count']) ?></td>
                        <td class="text-end"><a class="btn btn-outline-light btn-sm" href="<?= e(route('inspections.show', ['id' => $i['id']])) ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php if ($items !== []): ?>
    <?= pagination($itemsPaginator, $queryString !== '' ? '?' . $queryString : '', 'Submitted inspection pages', 'inspections_page') ?>
<?php endif; ?>
