<?php
/**
 * @var array<string,mixed> $requirement
 * @var array<string,mixed> $template
 * @var array<int,array<string,mixed>> $groups
 * @var array<int,array<string,mixed>> $items
 */
?>
<div class="row g-4">
    <div class="col-12 col-lg-10 mx-auto">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <div class="text-muted small">Inspection</div>
                        <div class="fw-semibold"><?= e($requirement['period_label']) ?> &middot; <?= e($requirement['block_code']) ?> / <?= e($requirement['lab_code']) ?></div>
                        <div class="text-muted small"><?= e($requirement['lab_name']) ?></div>
                    </div>
                    <div class="text-end">
                        <div class="text-muted small">Template</div>
                        <div class="fw-semibold"><?= e($template['name']) ?> v<?= e((string)$template['version']) ?></div>
                    </div>
                </div>
            </div>
        </div>
        <form method="post" action="<?= e(route('inspections.submit', ['id' => $requirement['id']])) ?>">
            <?= csrf_field() ?>
            <?php
            $grouped = [];
            foreach ($items as $item) {
                $gid = $item['group_id'] ? (int)$item['group_id'] : 0;
                $grouped[$gid][] = $item;
            }
            ?>
            <?php foreach ($groups as $group): ?>
                <div class="card mb-3">
                    <div class="card-header"><?= e($group['name']) ?></div>
                    <div class="card-body">
                        <?php if (!empty($group['description'])): ?><p class="text-muted small mb-3"><?= e($group['description']) ?></p><?php endif; ?>
                        <?php $gid = (int)$group['id']; if (!empty($grouped[$gid])): foreach ($grouped[$gid] as $item): ?>
                            <div class="mb-4 pb-3 border-bottom border-secondary-subtle">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($item['prompt']) ?></div>
                                        <?php if ($item['help_text']): ?><div class="text-muted small"><?= e($item['help_text']) ?></div><?php endif; ?>
                                        <?php if ((int)$item['is_mandatory'] === 1): ?><span class="badge bg-warning text-dark mt-1">Required</span><?php endif; ?>
                                    </div>
                                    <div class="text-muted small"><?= e($item['code']) ?></div>
                                </div>
                                <div class="d-flex gap-3 flex-wrap">
                                    <label class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="answers[<?= e((string)$item['id']) ?>]" value="yes" required>
                                        <span class="form-check-label">Yes</span>
                                    </label>
                                    <label class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="answers[<?= e((string)$item['id']) ?>]" value="no" required>
                                        <span class="form-check-label">No</span>
                                    </label>
                                    <label class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="answers[<?= e((string)$item['id']) ?>]" value="na" required>
                                        <span class="form-check-label">N/A</span>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!empty($grouped[0])): ?>
                <div class="card mb-3">
                    <div class="card-header">General</div>
                    <div class="card-body">
                        <?php foreach ($grouped[0] as $item): ?>
                            <div class="mb-4 pb-3 border-bottom border-secondary-subtle">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($item['prompt']) ?></div>
                                        <?php if ($item['help_text']): ?><div class="text-muted small"><?= e($item['help_text']) ?></div><?php endif; ?>
                                        <?php if ((int)$item['is_mandatory'] === 1): ?><span class="badge bg-warning text-dark mt-1">Required</span><?php endif; ?>
                                    </div>
                                    <div class="text-muted small"><?= e($item['code']) ?></div>
                                </div>
                                <div class="d-flex gap-3 flex-wrap">
                                    <label class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="answers[<?= e((string)$item['id']) ?>]" value="yes" required>
                                        <span class="form-check-label">Yes</span>
                                    </label>
                                    <label class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="answers[<?= e((string)$item['id']) ?>]" value="no" required>
                                        <span class="form-check-label">No</span>
                                    </label>
                                    <label class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="answers[<?= e((string)$item['id']) ?>]" value="na" required>
                                        <span class="form-check-label">N/A</span>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <div class="card mb-3">
                <div class="card-header">Remarks</div>
                <div class="card-body">
                    <textarea class="form-control" name="remarks" rows="4" placeholder="Optional inspection remarks..."></textarea>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Submit Inspection</button>
                <a href="<?= e(route('inspections.index')) ?>" class="btn btn-outline-light">Cancel</a>
            </div>
        </form>
    </div>
</div>
