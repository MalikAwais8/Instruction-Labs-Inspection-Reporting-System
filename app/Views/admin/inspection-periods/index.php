<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $periods
 * @var array<int,array<string,mixed>> $schedules
 * @var int $scheduleId
 * @var bool $showSuperseded
 * @var \App\Support\Paginator $paginator
 * @var string $queryString
 */
$weekdayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$canManage = can_any(['inspection_periods.manage', 'schedules.manage']);
$canForceDelete = $canManage && can_any(['system.config', 'system.force_delete']);
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h2 class="h5 mb-0">Inspection Periods</h2>
    </div>
    <?php if (can('schedules.view')): ?>
        <a href="<?= e(route('admin.schedules.index')) ?>" class="btn btn-outline-secondary btn-sm">Back to Schedules</a>
    <?php else: ?>
        <a href="<?= e(route('dashboard.index')) ?>" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
    <?php endif; ?>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small">Schedule</label>
                <select class="form-select" name="schedule_id">
                    <option value="0">All schedules</option>
                    <?php foreach ($schedules as $s): ?>
                        <option value="<?= e((string) $s['id']) ?>" <?= (int) $s['id'] === $scheduleId ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <div class="form-check ms-2 mt-4">
                    <input class="form-check-input" type="checkbox" id="show_superseded" name="show_superseded" value="1" <?= $showSuperseded ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="show_superseded">Show archived</label>
                </div>
            </div>
            <div class="col-md-2"><button class="btn btn-primary btn-sm">Filter</button></div>
        </form>
    </div>
</div>


<div class="card">
    <?php if ($canManage): ?>
        <div class="card-header d-flex gap-2 align-items-center flex-wrap justify-content-between">
            <form method="post" action="<?= e(route('admin.inspection_periods.bulk')) ?>" id="bulk-form-periods" class="d-flex gap-2 align-items-center flex-wrap" data-bulk-form data-bulk-item=".periodChk" data-bulk-label="#bulk-count-periods">
                <?= csrf_field() ?>
                <?php if ($scheduleId > 0): ?>
                    <input type="hidden" name="schedule_id" value="<?= e((string) $scheduleId) ?>">
                <?php endif; ?>
                <?php if ($showSuperseded): ?>
                    <input type="hidden" name="show_superseded" value="1">
                <?php endif; ?>
                <select class="form-select form-select-sm" name="bulk_action" style="width:auto;min-width:15rem" data-bulk-action>
                    <option value="">Bulk actions…</option>
                    <option value="delete">Delete selected (blocked if inspections exist)</option>
                    <?php if ($canForceDelete): ?>
                        <option value="force_delete">Force delete selected (removes inspections &amp; damage)</option>
                    <?php endif; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-outline-danger" data-bulk-apply disabled>Apply</button>
                <span class="small text-secondary" id="bulk-count-periods">0 selected</span>
            </form>
        </div>
    <?php endif; ?>
    <?php if ($periods === []): ?>
        <div class="card-body"><p class="text-secondary small mb-0">No generated inspection periods found.</p></div>
    <?php else: ?>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-dark table-hover mb-0 align-middle">
                <thead>
                <tr>
                    <?php if ($canManage): ?><th style="width:2.5rem"><input type="checkbox" class="form-check-input" aria-label="Select all inspection periods" data-bulk-select-all=".periodChk"></th><?php endif; ?>
                    <th>Period</th>
                    <th>Schedule</th>
                    <th>Slot</th>
                    <th>Opens</th>
                    <th>Due</th>
                    <th>Catch-up closes</th>
                    <th>Status</th>
                    <th class="text-center">Reqs</th>
                    <th class="text-center">Inspections</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($periods as $p): ?>
                    <?php
                    $reqCount = (int) ($p['requirement_count'] ?? 0);
                    $inspCount = (int) ($p['inspection_count'] ?? 0);
                    $damageCount = (int) ($p['damage_count'] ?? 0);
                    $wd = (int) ($p['weekday'] ?? 0);
                    $slotLabel = $weekdayNames[$wd] ?? (string) $wd;
                    if (($p['slot_label'] ?? '') !== '') {
                        $slotLabel .= ' — ' . $p['slot_label'];
                    }
                    $opens = format_datetime($p['opens_at'] ?? null, 'Y-m-d H:i');
                    $due = format_datetime($p['due_at'] ?? null, 'Y-m-d H:i');
                    $catchUpCloses = format_datetime($p['closes_at'] ?? null, 'Y-m-d H:i');
                    ?>
                    <tr>
                        <?php if ($canManage): ?>
                            <td><input type="checkbox" class="form-check-input periodChk" name="ids[]" value="<?= e((string) $p['id']) ?>" form="bulk-form-periods" aria-label="Select period <?= e((string) ($p['period_label'] ?? '#' . $p['id'])) ?>"></td>
                        <?php endif; ?>
                        <td><?= e((string) ($p['period_label'] ?? '#' . $p['id'])) ?></td>
                        <td><?= e((string) ($p['schedule_name'] ?? '')) ?></td>
                        <td><?= e($slotLabel) ?></td>
                        <td><?= e($opens) ?></td>
                        <td><?= e($due) ?></td>
                        <td><?= e($catchUpCloses) ?></td>
                        <td>
                            <?php if (($p['superseded_at'] ?? null) !== null): ?>
                                <span class="badge bg-dark" title="<?= e((string) ($p['superseded_reason'] ?? 'Archived after regeneration')) ?>">superseded</span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?= e((string) ($p['status'] ?? '')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= e((string) $reqCount) ?></td>
                        <td class="text-center"><?= e((string) $inspCount) ?></td>
                        <td class="text-end">
                            <?php if ($canManage): ?>
                                <form method="post" action="<?= e(route('admin.inspection_periods.destroy', ['id' => $p['id']])) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Delete this period? If inspections exist, normal delete is blocked and you will be told what must be removed first.">Delete</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canForceDelete): ?>
                                <form method="post" action="<?= e(route('admin.inspection_periods.force_destroy', ['id' => $p['id']])) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="FORCE DELETE period '<?= e((string) ($p['period_label'] ?? '')) ?>'? This permanently deletes its requirements, <?= e((string) $inspCount) ?> inspection(s), their answers and <?= e((string) $damageCount) ?> linked damage report(s). This cannot be undone.">Force delete</button>
                                </form>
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

<?php if ($periods !== []): ?>
    <?= pagination($paginator, $queryString !== '' ? '?' . $queryString : '', 'Inspection period pages') ?>
<?php endif; ?>
