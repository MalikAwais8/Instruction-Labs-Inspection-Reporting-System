<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $requirements
 * @var array<int,array<string,mixed>> $missedRequirements
 * @var array<int,array<string,mixed>> $history
 * @var \App\Support\Paginator $requirementsPaginator
 * @var \App\Support\Paginator $historyPaginator
 * @var bool $canViewAllSubmitted
 * @var array<int,array<string,mixed>> $allInspections
 * @var array<string,mixed> $allFilters
 * @var array<int,array<string,mixed>> $allBlocks
 * @var array<int,array<string,mixed>> $allLabs
 * @var array<int,array<string,mixed>> $allUsers
 * @var string $allQueryString
 * @var \App\Support\Paginator $allInspectionsPaginator
 */
$canSubmit = can('inspections.submit');
$missedRequirements = $missedRequirements ?? [];
$canViewAllSubmitted = (bool) ($canViewAllSubmitted ?? false);
$allInspections = $allInspections ?? [];
$allFilters = $allFilters ?? [];
$allBlocks = $allBlocks ?? [];
$allLabs = $allLabs ?? [];
$allUsers = $allUsers ?? [];
$allQueryString = $allQueryString ?? '';
?>
<div class="row g-4">
    <?php if ($canViewAllSubmitted): ?>
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span>All Submitted Inspections</span>
                    <span class="text-muted small"><?= e((string) $allInspectionsPaginator->total()) ?> records</span>
                </div>
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <div class="col-md-2"><label class="form-label small">From</label><input type="date" class="form-control" name="from" value="<?= e((string) ($allFilters['from'] ?? '')) ?>"></div>
                        <div class="col-md-2"><label class="form-label small">To</label><input type="date" class="form-control" name="to" value="<?= e((string) ($allFilters['to'] ?? '')) ?>"></div>
                        <div class="col-md-2"><label class="form-label small">Block</label><select class="form-select" name="block_id"><option value="">All</option><?php foreach ($allBlocks as $b): ?><option value="<?= e((string) $b['id']) ?>" <?= (string) ($allFilters['block_id'] ?? '') === (string) $b['id'] ? 'selected' : '' ?>><?= e($b['code']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-2"><label class="form-label small">Lab</label><select class="form-select" name="lab_id"><option value="">All</option><?php foreach ($allLabs as $l): ?><option value="<?= e((string) $l['id']) ?>" <?= (string) ($allFilters['lab_id'] ?? '') === (string) $l['id'] ? 'selected' : '' ?>><?= e($l['code']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-2"><label class="form-label small">Inspector/Exec</label><select class="form-select" name="exec_id"><option value="">All</option><?php foreach ($allUsers as $u): ?><option value="<?= e((string) $u['id']) ?>" <?= (string) ($allFilters['exec_id'] ?? '') === (string) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-1"><label class="form-label small">Result</label><select class="form-select" name="result"><option value="">All</option><option value="pass" <?= ($allFilters['result'] ?? '') === 'pass' ? 'selected' : '' ?>>Pass</option><option value="fail" <?= ($allFilters['result'] ?? '') === 'fail' ? 'selected' : '' ?>>Fail</option></select></div>
                        <div class="col-md-1"><label class="form-label small">Failed</label><select class="form-select" name="failed"><option value="">All</option><option value="1" <?= ($allFilters['failed'] ?? '') === '1' ? 'selected' : '' ?>>Yes</option></select></div>
                        <div class="col-md-1"><label class="form-label small">Req Status</label><select class="form-select" name="req_status"><option value="">Any</option><option value="pending" <?= ($allFilters['req_status'] ?? '') === 'pending' ? 'selected' : '' ?>>Pending</option><option value="overdue" <?= ($allFilters['req_status'] ?? '') === 'overdue' ? 'selected' : '' ?>>Overdue</option><option value="missed" <?= ($allFilters['req_status'] ?? '') === 'missed' ? 'selected' : '' ?>>Missed</option><option value="reinspection_required" <?= ($allFilters['req_status'] ?? '') === 'reinspection_required' ? 'selected' : '' ?>>Reinspection</option><option value="submitted" <?= ($allFilters['req_status'] ?? '') === 'submitted' ? 'selected' : '' ?>>Submitted</option></select></div>
                        <div class="col-12"><button class="btn btn-primary btn-sm">Filter</button> <a class="btn btn-outline-light btn-sm" href="<?= e(route('inspections.index')) ?>">Reset</a></div>
                    </form>
                </div>
                <?php if ($allInspections === []): ?>
                    <div class="card-body"><p class="text-secondary small mb-0">No submitted inspections found for the selected filters.</p></div>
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
                                <?php foreach ($allInspections as $i): ?>
                                    <tr>
                                        <td><?= e($i['reference_number']) ?></td>
                                        <td><?= e($i['inspection_date']) ?></td>
                                        <td><?= e($i['block_code']) ?></td>
                                        <td><?= e($i['lab_code']) ?></td>
                                        <td><?= e($i['inspector_name']) ?></td>
                                        <td>
                                            <span class="badge bg-<?= ($i['result'] ?? '') === 'pass' ? 'success' : (($i['result'] ?? '') === 'fail' ? 'danger' : 'warning') ?>"><?= e($i['result']) ?></span>
                                            <?= submitted_late_badge($i['overdue_flag'] ?? 0) ?>
                                            <?php if (!empty($i['is_superseded'])): ?><span class="badge bg-secondary ms-1">superseded</span><?php endif; ?>
                                        </td>
                                        <td><?= e((string) ($i['failed_count'] ?? 0)) ?></td>
                                        <td class="text-end"><a class="btn btn-outline-light btn-sm" href="<?= e(route('inspections.show', ['id' => $i['id']])) ?>">View</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($allInspections !== []): ?>
                <?= pagination($allInspectionsPaginator, $allQueryString !== '' ? '?' . $allQueryString : '', 'All submitted inspection pages', 'all_inspections_page') ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Outstanding Inspections</span>
            </div>
            <?php if ($requirements === []): ?>
                <div class="card-body"><p class="text-secondary small mb-0">No outstanding inspections.</p></div>
            <?php else: ?>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-dark table-hover mb-0 align-middle">
                            <thead>
                            <tr>
                                <th>Period</th>
                                <th>Block</th>
                                <th>Lab</th>
                                <th>Due time</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($requirements as $req): ?>
                                <tr>
                                    <td><?= e($req['period_label']) ?></td>
                                    <td><?= e($req['block_code'] . ' - ' . $req['block_name']) ?></td>
                                    <td><?= e($req['lab_code'] . ' - ' . $req['lab_name']) ?>
                                         <span class="badge text-bg-<?= ($req['inspection_mode'] ?? 'detailed') === 'quick' ? 'primary' : 'secondary' ?> ms-1"><?= ($req['inspection_mode'] ?? 'detailed') === 'quick' ? 'quick' : 'detailed' ?></span></td>
                                    <td class="text-nowrap small" title="<?= e(format_datetime($req['due_at'] ?? null, 'M j, Y H:i')) ?>">
                                        <?= e(format_datetime($req['due_at'] ?? null, 'H:i')) ?>
                                    </td>
                                    <td><span class="badge bg-<?= ($req['status'] ?? '') === 'overdue' ? 'danger' : (($req['status'] ?? '') === 'reinspection_required' ? 'info' : 'warning text-dark') ?>"><?= e($req['status']) ?></span></td>
                                    <td class="text-end">
                                        <?php if ($canSubmit && (int) ($req['can_start'] ?? 0) === 1): ?>
                                            <a class="btn btn-primary btn-sm" href="<?= e(route('inspections.start', ['id' => $req['id']])) ?>">Start Inspection</a>
                                        <?php else: ?>
                                            <?php
                                            $opensAt = strtotime((string) ($req['opens_at'] ?? ''));
                                            $windowLabel = $opensAt !== false && $opensAt > time() ? 'Not open yet' : 'Window closed';
                                            ?>
                                            <span class="badge bg-secondary" title="Opens <?= e(format_datetime($req['opens_at'] ?? null, 'M j, Y H:i')) ?>"><?= e($windowLabel) ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($requirements !== []): ?>
            <?= pagination($requirementsPaginator, '', 'Outstanding inspection pages', 'requirements_page') ?>
        <?php endif; ?>
    </div>

    <?php if ($missedRequirements !== []): ?>
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>My Missed Requirements</span>
                    <span class="badge bg-danger"><?= e((string) count($missedRequirements)) ?> shown</span>
                </div>
                <div class="card-body">
                    <p class="small text-secondary mb-3">
                        These slots closed before submission. They remain visible for the record and are not available again for reinspection.
                    </p>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-dark table-hover mb-0 align-middle">
                            <thead>
                            <tr>
                                <th>Period</th>
                                <th>Block</th>
                                <th>Lab</th>
                                <th>Due time</th>
                                <th>Status</th>
                                <th>Outcome</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($missedRequirements as $missed): ?>
                                <tr>
                                    <td><?= e($missed['period_label']) ?></td>
                                    <td><?= e($missed['block_code'] . ' - ' . $missed['block_name']) ?></td>
                                    <td><?= e($missed['lab_code'] . ' - ' . $missed['lab_name']) ?></td>
                                    <td class="text-nowrap small" title="<?= e(format_datetime($missed['due_at'] ?? null, 'M j, Y H:i')) ?>">
                                        <?= e(format_datetime($missed['due_at'] ?? null, 'M j, Y H:i')) ?>
                                    </td>
                                    <td><?= status_badge('missed') ?></td>
                                    <td class="small text-secondary">Not available</td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="col-12">
        <div class="card">
            <div class="card-header">My Inspection History</div>
            <?php if ($history === []): ?>
                <div class="card-body"><p class="text-secondary small mb-0">No history yet.</p></div>
            <?php else: ?>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-dark table-hover mb-0 align-middle">
                            <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Block</th>
                                <th>Lab</th>
                                <th>Date</th>
                                <th>Result</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($history as $h): ?>
                                <tr>
                                    <td><?= e($h['reference_number']) ?></td>
                                    <td><?= e($h['block_code']) ?></td>
                                    <td><?= e($h['lab_code']) ?></td>
                                    <td class="text-nowrap small" title="<?= e(format_datetime($h['submitted_at'] ?? null, 'M j, Y H:i')) ?>">
                                        <?= e(format_datetime($h['submitted_at'] ?? null, 'M j, H:i')) ?>
                                    </td>
                                    <td>
                                         <span class="badge bg-<?= $h['result'] === 'pass' ? 'success' : ($h['result'] === 'fail' ? 'danger' : 'warning') ?>"><?= e($h['result']) ?></span>
                                         <?= submitted_late_badge($h['overdue_flag'] ?? 0) ?>
                                         <?php if (!empty($h['is_superseded'])): ?><span class="badge bg-secondary ms-1">superseded</span><?php endif; ?>
                                     </td>
                                    <td class="text-end"><a class="btn btn-outline-light btn-sm" href="<?= e(route('inspections.show', ['id' => $h['id']])) ?>">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($history !== []): ?>
            <?= pagination($historyPaginator, '', 'Inspection history pages', 'history_page') ?>
        <?php endif; ?>
    </div>
</div>
