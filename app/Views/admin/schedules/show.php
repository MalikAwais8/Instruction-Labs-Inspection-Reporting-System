<?php
/**
 * @var array<string,mixed> $schedule
 * @var array<int,array<string,mixed>> $slots
 * @var array<int,array<string,mixed>> $scheduleLabs
 * @var array<int,array<string,mixed>> $labs
 * @var array<int,array<string,mixed>> $users
 * @var array<int,array<string,mixed>> $templates
 * @var array<int,array{id:int,label:string,executive_id:?int,executive_name:?string}> $labOptions
 * @var array<int,array{value:int,label:string,next_date:string}> $weekdayOptions
 * @var string $generationAnchor
 */
$canManage = can('schedules.manage');
$canForceDelete = $canManage && can_any(['system.config', 'system.force_delete']);
$generationWeeks = max(1, min(4, (int) ($schedule['generation_weeks'] ?? 1)));
$generationLabel = match ($generationWeeks) {
    2 => '2 weeks',
    3 => '3 weeks',
    4 => '4 weeks (about a month)',
    default => '1 week',
};
?>
<div class="row g-4">
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                <div class="row g-3 align-items-center">
                    <div class="col-12 col-lg">
                        <h2 class="h5 mb-1"><?= e($schedule['name']) ?></h2>
                        <p class="small text-secondary mb-0">
                            Generation window: <span class="badge text-bg-light border"><?= e($generationLabel) ?></span>
                            <span class="ms-1">Generates from the week of <?= e(format_date($generationAnchor, 'M j, Y')) ?>. Edit it below to change.</span>
                        </p>
                    </div>
                    <div class="col-12 col-lg-auto">
                        <div class="d-flex flex-wrap gap-2 justify-content-lg-end" role="toolbar" aria-label="Schedule actions">
                            <?php if (can_any(['schedules.manage', 'schedules.generate'])): ?>
                                <form method="post" action="<?= e(route('admin.schedules.generate', ['id' => $schedule['id']])) ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-primary btn-sm">Generate Periods &amp; Requirements</button>
                                </form>
                            <?php endif; ?>
                            <a href="<?= e(route('admin.inspection_periods.index', ['schedule_id' => $schedule['id']])) ?>" class="btn btn-outline-info btn-sm">Generated Periods</a>
                            <a href="<?= e(route('admin.schedules.index')) ?>" class="btn btn-outline-secondary btn-sm">Back to Schedules</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($canManage): ?>
            <div class="card border-danger mt-3">
                <div class="card-header text-danger">Danger zone</div>
                <div class="card-body">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg">
                        </div>
                        <div class="col-12 col-lg-auto">
                            <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
                                <form method="post" action="<?= e(route('admin.schedules.destroy', ['id' => $schedule['id']])) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Delete this schedule? If periods/inspections exist, deletion will be blocked and you will be told what must be removed first.">Delete Schedule</button>
                                </form>
                                <?php if ($canForceDelete): ?>
                                    <form method="post" action="<?= e(route('admin.schedules.force_destroy', ['id' => $schedule['id']])) ?>">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="FORCE DELETE this schedule and ALL generated data (periods, requirements, inspections/answers, linked damage reports, slots and lab links)? This cannot be undone.">Force delete (admin)</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canManage): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header">Schedule details (edit)</div>
            <div class="card-body">
                <form method="post" action="<?= e(route('admin.schedules.update', ['id' => $schedule['id']])) ?>" class="row g-3">
                    <?= csrf_field() ?>
                    <div class="col-md-6">
                        <label class="form-label">Name</label>
                        <input class="form-control" name="name" value="<?= e((string) $schedule['name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Checklist template</label>
                        <select class="form-select" name="template_id" required>
                            <?php foreach (($templates ?? []) as $t): ?>
                                <option value="<?= e((string) $t['id']) ?>" <?= (int) $t['id'] === (int) $schedule['template_id'] ? 'selected' : '' ?>>
                                    <?= e($t['code'] . ' v' . $t['version'] . ' - ' . $t['name']) ?> (<?= e((string) $t['status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="generation_weeks">Generation window</label>
                        <select class="form-select" id="generation_weeks" name="generation_weeks" required>
                            <option value="1" <?= $generationWeeks === 1 ? 'selected' : '' ?>>1 week (start week only)</option>
                            <option value="2" <?= $generationWeeks === 2 ? 'selected' : '' ?>>2 weeks</option>
                            <option value="3" <?= $generationWeeks === 3 ? 'selected' : '' ?>>3 weeks</option>
                            <option value="4" <?= $generationWeeks === 4 ? 'selected' : '' ?>>4 weeks (about a month)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Active from</label>
                        <input type="date" class="form-control" name="active_from" value="<?= e((string) $schedule['active_from']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Active to (optional)</label>
                        <input type="date" class="form-control" name="active_to" value="<?= e((string) ($schedule['active_to'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Timezone</label>
                        <input class="form-control" name="timezone" value="<?= e((string) ($schedule['timezone'] ?? 'Asia/Karachi')) ?>">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" <?= (int) $schedule['is_active'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="2"><?= e((string) ($schedule['description'] ?? '')) ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="2"><?= e((string) ($schedule['notes'] ?? '')) ?></textarea>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary btn-sm" type="submit">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header">Slots</div>
            <div class="card-body">
                <?php if ($canManage): ?>
                <form method="post" action="<?= e(route('admin.schedules.slots.store', ['id' => $schedule['id']])) ?>" class="row g-2 mb-3 align-items-end">
                    <?= csrf_field() ?>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm mb-1">Slot #</label>
                        <input class="form-control form-control-sm" type="number" min="1" name="slot_no" value="1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label form-label-sm mb-1">Weekday</label>
                        <select class="form-select form-select-sm" name="weekday" required>
                            <?php foreach ($weekdayOptions as $option): ?>
                                <option value="<?= e((string) $option['value']) ?>">
                                    <?= e($option['label']) ?> · <?= e(format_date($option['next_date'], 'M j')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label form-label-sm mb-1">Label</label>
                        <input class="form-control form-control-sm" name="label" placeholder="e.g. Slot 1" value="Slot 1" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm mb-1">Opens</label>
                        <input class="form-control form-control-sm" type="time" name="opens_at" value="<?= e((string) config('app.business_hours.opens')) ?>" step="60" min="<?= e((string) config('app.business_hours.opens')) ?>" max="<?= e((string) config('app.business_hours.due')) ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm mb-1">Due</label>
                        <input class="form-control form-control-sm" type="time" name="due_at" value="<?= e((string) config('app.business_hours.due')) ?>" step="60" min="<?= e((string) config('app.business_hours.opens')) ?>" max="<?= e((string) config('app.business_hours.due')) ?>" required>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary btn-sm">Add Slot</button>
                    </div>
                </form>
                <?php endif; ?>
                <?php if ($slots === []): ?>
                    <p class="text-secondary small mb-0">No slots added</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead><tr><th>#</th><th>Weekday</th><th>Next date</th><th>Label</th><th>Opens</th><th>Due</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($slots as $slot): ?>
                            <?php
                            $wd = (int) ($slot['weekday'] ?? 0);
                            $weekday = $weekdayOptions[$wd] ?? null;
                            $weekdayLabel = $weekday['label'] ?? ((string) $wd);
                            $nextDate = $weekday['next_date'] ?? '';
                            $opensDisplay = substr((string) ($slot['opens_at'] ?? ''), 0, 5);
                            $dueDisplay = substr((string) ($slot['due_at'] ?? ''), 0, 5);
                            ?>
                            <tr>
                                <td><?= e((string) $slot['slot_no']) ?></td>
                                <td><?= e($weekdayLabel) ?></td>
                                <td class="small">
                                    <?= e(format_date($nextDate, 'M j')) ?>
                                </td>
                                <td><?= e($slot['label']) ?></td>
                                <td><?= e($opensDisplay) ?></td>
                                <td><?= e($dueDisplay) ?></td>
                                <td><span class="badge bg-<?= ((int)($slot['is_active'] ?? 0) === 1) ? 'success' : 'secondary' ?>"><?= ((int)($slot['is_active'] ?? 0) === 1) ? 'Active' : 'Inactive' ?></span></td>
                                <td class="text-end">
                                    <?php if (!$canManage): ?><span class="text-secondary">—</span><?php else: ?>
                                    <div class="dropdown">
                                        <button class="btn btn-outline-secondary btn-sm dropdown-toggle slot-actions-toggle" type="button" id="slot-actions-<?= (int) $slot['id'] ?>" data-bs-toggle="dropdown" data-dropdown-container="body" aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="slot-actions-<?= (int) $slot['id'] ?>">
                                            <li>
                                                <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#slot-edit-<?= (int) $slot['id'] ?>">Edit</button>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form method="post" action="<?= e(route('admin.schedules.slots.toggle', ['id' => $schedule['id'], 'slotId' => $slot['id']])) ?>">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="dropdown-item"><?= ((int)($slot['is_active'] ?? 0) === 1) ? 'Deactivate' : 'Activate' ?></button>
                                                </form>
                                            </li>
                                            <li>
                                                <form method="post" action="<?= e(route('admin.schedules.slots.destroy', ['id' => $schedule['id'], 'slotId' => $slot['id']])) ?>">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="dropdown-item text-danger" data-confirm="Delete this slot? If periods/inspections were generated for it, deletion will be blocked with an explanation.">Delete</button>
                                                </form>
                                            </li>
                                            <?php if ($canForceDelete): ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <form method="post" action="<?= e(route('admin.schedules.slots.force_destroy', ['id' => $schedule['id'], 'slotId' => $slot['id']])) ?>">
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="dropdown-item text-danger" data-confirm="FORCE DELETE this slot and ALL generated periods/requirements/inspections and linked damage reports for it? This cannot be undone.">Force delete</button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <span>Target Labs</span>
                <span class="badge text-bg-light border"><?= count($scheduleLabs) ?> targeted</span>
            </div>
            <div class="card-body">
                <?php if ($canManage): ?>
                <form method="post" action="<?= e(route('admin.schedules.labs.add', ['id' => $schedule['id']])) ?>" class="row g-2 mb-3 align-items-end">
                    <?= csrf_field() ?>
                    <div class="col-md-9">
                        <label class="form-label form-label-sm mb-1">Lab (executive comes from Assignments)</label>
                        <select class="form-select form-select-sm" name="lab_id" data-lab-select required>
                            <?php foreach ($labOptions as $labOption): ?>
                                <option value="<?= e((string) $labOption['id']) ?>">
                                    <?= e($labOption['label']) ?>
                                    <?php if ($labOption['executive_name'] !== null): ?>
                                        · <?= e($labOption['executive_name']) ?>
                                    <?php else: ?>
                                        · no assignment
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="all_labs" value="1" id="all_labs" data-target-all-labs>
                            <label class="form-check-label small" for="all_labs">
                                <strong>Target all labs</strong> — add every created lab to this schedule at once.
                            </label>
                        </div>
                    </div>
                    <div class="col-md-3"><button class="btn btn-primary btn-sm w-100" data-lab-submit>Add lab</button></div>
                </form>
                <?php endif; ?>
                <?php if ($scheduleLabs === []): ?>
                    <p class="text-secondary small mb-0">No labs added</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead><tr><th>Lab</th><th>Block</th><th>Executive</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($scheduleLabs as $sl): ?>
                            <tr>
                                <td><?= e($sl['code'] . ' - ' . $sl['name']) ?></td>
                                <td><?= e($sl['block_name']) ?></td>
                                <td><?= e($sl['exec_name'] ?? '-') ?></td>
                                <td class="text-end">
                                    <?php if ($canManage): ?>
                                        <form method="post" action="<?= e(route('admin.schedules.labs.remove', ['id' => $schedule['id'], 'scheduleLabId' => $sl['id']])) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-outline-danger btn-sm" data-confirm="Remove this lab from the schedule? Existing generated periods/requirements for it may remain.">Remove</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-secondary">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
    <?php foreach ($slots as $slot): ?>
        <?php
        $modalId = 'slot-edit-' . (int) $slot['id'];
        $slotWeekday = (int) ($slot['weekday'] ?? 0);
        $slotOpens = substr((string) ($slot['opens_at'] ?? ''), 0, 5);
        $slotDue = substr((string) ($slot['due_at'] ?? ''), 0, 5);
        ?>
        <div class="modal fade" id="<?= e($modalId) ?>" data-slot-edit-modal tabindex="-1" aria-labelledby="<?= e($modalId) ?>-title" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="post" action="<?= e(route('admin.schedules.slots.update', ['id' => $schedule['id'], 'slotId' => $slot['id']])) ?>">
                        <?= csrf_field() ?>
                        <div class="modal-header">
                            <h5 class="modal-title" id="<?= e($modalId) ?>-title">Edit slot: <?= e((string) $slot['label']) ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label form-label-sm mb-1">Slot #</label>
                                    <input class="form-control form-control-sm" type="number" min="1" max="255" name="slot_no" value="<?= (int) $slot['slot_no'] ?>" required>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label form-label-sm mb-1">Weekday</label>
                                    <select class="form-select form-select-sm" name="weekday" required>
                                        <?php foreach ($weekdayOptions as $option): ?>
                                            <option value="<?= e((string) $option['value']) ?>" <?= $slotWeekday === (int) $option['value'] ? 'selected' : '' ?>>
                                                <?= e($option['label']) ?> · <?= e(format_date($option['next_date'], 'M j')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label form-label-sm mb-1">Label</label>
                                    <input class="form-control form-control-sm" name="label" value="<?= e((string) $slot['label']) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label form-label-sm mb-1">Opens</label>
                                    <input class="form-control form-control-sm" type="time" name="opens_at" value="<?= e($slotOpens) ?>" step="60" min="<?= e((string) config('app.business_hours.opens')) ?>" max="<?= e((string) config('app.business_hours.due')) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label form-label-sm mb-1">Due</label>
                                    <input class="form-control form-control-sm" type="time" name="due_at" value="<?= e($slotDue) ?>" step="60" min="<?= e((string) config('app.business_hours.opens')) ?>" max="<?= e((string) config('app.business_hours.due')) ?>" required>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm">Save slot</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
