<?php
/**
 * Shared create/edit form for an assignment.
 *
 * @var array<string,mixed>|null $assignment
 * @var array<int,array<string,mixed>> $users
 * @var array<int,array<string,mixed>> $blocks
 * @var array<int,array<string,mixed>> $labs
 * @var bool $splitEligible
 * @var int $splitThreshold
 */
$assignment = $assignment ?? null;
$editing = $assignment !== null;
$splitEligible = (bool) ($splitEligible ?? false);
$splitThreshold = (int) ($splitThreshold ?? 40);
$currentType = $editing ? (string) ($assignment['assignment_type'] ?? 'lab') : 'lab';
$action = $editing
    ? route('admin.assignments.update', ['id' => $assignment['id']])
    : route('admin.assignments.store');
$old = old_input();
$value = static function (string $key, $default = '') use ($assignment, $old) {
    if ($old !== [] && array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    return $assignment !== null && $assignment[$key] !== null ? (string) $assignment[$key] : (string) $default;
};

$selectedLabIds = [];
if ($old !== []) {
    $postedLabs = $old['lab_ids'] ?? ($old['lab_id'] ?? []);
    if (!is_array($postedLabs)) {
        $postedLabs = $postedLabs !== '' ? [$postedLabs] : [];
    }
    foreach ($postedLabs as $postedLabId) {
        $selectedLabIds[] = (string) $postedLabId;
    }
} elseif ($editing && !empty($assignment['lab_id'])) {
    $selectedLabIds[] = (string) $assignment['lab_id'];
}
$selectedLabIds = array_values(array_unique($selectedLabIds));
$selectedBlockId = $value('block_id', $currentType === 'block' ? (string) ($assignment['block_id'] ?? '') : '');

$blockLabel = 'this block';
if ($editing && $currentType === 'block') {
    foreach ($blocks as $block) {
        if ((string) $block['id'] === $selectedBlockId) {
            $blockLabel = $block['code'] . ' — ' . $block['name'];
            break;
        }
    }
}
?>
<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e($action) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="user_id" class="form-label">User <span class="text-danger">*</span></label>
                            <select class="form-select" id="user_id" name="user_id" required>
                                <option value="">Choose a user…</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?= e((string) $user['id']) ?>"
                                        <?= (string) $value('user_id') === (string) $user['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $user['full_name']) ?> (<?= e((string) $user['email']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="effective_from" class="form-label">Effective from <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="effective_from" name="effective_from"
                                   value="<?= e($value('effective_from')) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label for="effective_to" class="form-label">Effective to</label>
                            <input type="date" class="form-control" id="effective_to" name="effective_to"
                                   value="<?= e($value('effective_to')) ?>">
                        </div>

                        <?php if (!$editing || $currentType === 'lab'): ?>
                            <div class="col-12">
                                <label for="lab_ids" class="form-label">Lab(s) <span class="text-danger">*</span></label>
                                <select class="form-select" id="lab_ids" name="lab_ids[]" multiple size="6" required>
                                    <?php foreach ($labs as $lab): ?>
                                        <option value="<?= e((string) $lab['id']) ?>"
                                            <?= in_array((string) $lab['id'], $selectedLabIds, true) ? 'selected' : '' ?>>
                                            <?= e((string) $lab['block_code']) ?> · <?= e((string) $lab['code']) ?> — <?= e((string) $lab['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <?php if (!$editing): ?>
                            <div class="col-12">
                                <label for="block_id" class="form-label">Or assign a whole block (optional)</label>
                                <select class="form-select" id="block_id" name="block_id">
                                    <option value="">No block — use the lab selection above</option>
                                    <?php foreach ($blocks as $block): ?>
                                        <option value="<?= e((string) $block['id']) ?>"
                                            <?= $selectedBlockId === (string) $block['id'] ? 'selected' : '' ?>>
                                            <?= e((string) $block['code']) ?> — <?= e((string) $block['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php elseif ($currentType === 'block'): ?>
                            <div class="col-12">
                                <label class="form-label">Scope</label>
                                <input class="form-control" value="<?= e('All labs in ' . $blockLabel) ?>" disabled>
                                <input type="hidden" name="block_id" value="<?= e($selectedBlockId) ?>">
                            </div>
                        <?php endif; ?>

                        <?php if ($editing && $currentType === 'lab' && $splitEligible): ?>
                            <div class="col-md-3">
                                <label for="pc_start" class="form-label">Start PC</label>
                                <input type="number" class="form-control" id="pc_start" name="pc_start" min="1"
                                       value="<?= e($value('pc_start')) ?>" placeholder="1">
                            </div>
                            <div class="col-md-3">
                                <label for="pc_end" class="form-label">End PC</label>
                                <input type="number" class="form-control" id="pc_end" name="pc_end" min="1"
                                       value="<?= e($value('pc_end')) ?>" placeholder="Whole lab">
                            </div>
                            <div class="col-12">
                                <div class="form-text">
                                    Leave both PC fields blank to keep this executive responsible for the whole lab.
                                    All active ranges for a split lab must cover every PC exactly once.
                                    <?php if (can('assignments.split')): ?>
                                        Use
                                        <a href="<?= e(route('admin.assignments.split', ['lab_id' => $assignment['lab_id']])) ?>">Split large lab</a>
                                        to record the complete set in one step.
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php elseif ($editing && $currentType === 'lab'): ?>
                            <div class="col-12">
                                <div class="form-text">
                                    PC ranges are available only for quick-mode labs above the current
                                    <?= e((string) $splitThreshold) ?> PC split threshold.
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="col-12">
                            <label for="note" class="form-label">Note</label>
                            <input type="text" class="form-control" id="note" name="note" maxlength="255"
                                   value="<?= e($value('note')) ?>" placeholder="Why this assignment was made">
                        </div>

                        <?php if ($editing): ?>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="is_active"
                                           name="is_active" value="1" <?= $value('is_active', '1') === '1' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($editing): ?>
                        <div class="alert alert-info small mt-3 mb-0">
                            Changing the executive, lab, dates or active state recalculates only pending, overdue and
                            reinspection-required work whose window is still open. Submitted inspections and missed
                            windows keep their original inspector.
                        </div>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
                        <button type="submit" class="btn btn-primary"><?= icon('check') ?> <?= $editing ? 'Save changes' : 'Create assignment' ?></button>
                        <a href="<?= e(route('admin.assignments.index')) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>

                <?php if ($editing && (int) $assignment['is_active'] === 1): ?>
                    <hr class="my-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h2 class="h6 mb-1">Deactivate assignment</h2>
                        </div>
                        <form method="post" action="<?= e(route('admin.assignments.destroy', ['id' => $assignment['id']])) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Deactivate this assignment?"><?= icon('x') ?> Deactivate</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
