<?php
/**
 * Shared create/edit form for a Lab.
 *
 * @var array<string,mixed>|null $lab
 * @var array<int,array<string,mixed>> $blocks
 */
$lab = $lab ?? null;
$editing = $lab !== null;
$action = $editing
    ? route('admin.labs.update', ['id' => $lab['id']])
    : route('admin.labs.store');
$old = old_input();
$value = static function (string $key, $default = '') use ($lab, $old) {
    if ($old !== [] && array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    return $lab !== null && $lab[$key] !== null ? (string) $lab[$key] : (string) $default;
};
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e($action) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="block_id" class="form-label">Block <span class="text-danger">*</span></label>
                            <select class="form-select" id="block_id" name="block_id" required>
                                <option value="">Choose a block…</option>
                                <?php foreach ($blocks as $block): ?>
                                    <option value="<?= e((string) $block['id']) ?>"
                                        <?= (string) $value('block_id') === (string) $block['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $block['code']) ?> — <?= e((string) $block['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="code" class="form-label">Lab code <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="code" name="code" maxlength="30"
                                   value="<?= e($value('code')) ?>" required pattern="[A-Z0-9_-]+"
                                   placeholder="e.g. LAB-101">
                        </div>
                        <div class="col-md-3">
                            <label for="sort_order" class="form-label">Sort order</label>
                            <input type="number" class="form-control" id="sort_order" name="sort_order"
                                   value="<?= e($value('sort_order', '0')) ?>" min="0" max="9999">
                        </div>

                        <div class="col-md-6">
                            <label for="name" class="form-label">Lab name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" maxlength="120"
                                   value="<?= e($value('name')) ?>" required placeholder="e.g. Computer Networks Lab">
                        </div>
                        <div class="col-md-3">
                            <label for="room_no" class="form-label">Room number</label>
                            <input type="text" class="form-control" id="room_no" name="room_no" maxlength="50"
                                   value="<?= e($value('room_no')) ?>" placeholder="e.g. A-204">
                        </div>
                        <div class="col-md-3">
                            <label for="floor" class="form-label">Floor</label>
                            <input type="text" class="form-control" id="floor" name="floor" maxlength="30"
                                   value="<?= e($value('floor')) ?>" placeholder="e.g. 2nd">
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"
                                      maxlength="255"><?= e($value('description')) ?></textarea>
                        </div>

                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_active"
                                       name="is_active" value="1" <?= $value('is_active', '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_active">Active</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="requires_inspection"
                                       name="requires_inspection" value="1"
                                       <?= $value('requires_inspection', '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="requires_inspection">Requires inspection</label>
                            </div>
                        </div>

                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-12">
                            <div class="text-muted small text-uppercase fw-semibold">Inspection workflow</div>
                        </div>
                        <div class="col-md-4">
                            <label for="inspection_mode" class="form-label">Inspection mode</label>
                            <select class="form-select" id="inspection_mode" name="inspection_mode" data-quick-mode-toggle>
                                <option value="detailed" <?= $value('inspection_mode', 'detailed') === 'detailed' ? 'selected' : '' ?>>Detailed checklist</option>
                                <option value="quick" <?= $value('inspection_mode') === 'quick' ? 'selected' : '' ?>>Quick asset check</option>
                            </select>
                        </div>
                        <div class="col-md-3 quick-setting" data-quick-setting>
                            <label for="quick_pc_count" class="form-label">PC count</label>
                            <input type="number" class="form-control" id="quick_pc_count" name="quick_pc_count"
                                   value="<?= e($value('quick_pc_count', '40')) ?>" min="1" max="200">
                        </div>
                        <div class="col-md-2 quick-setting" data-quick-setting>
                            <label for="quick_pc_columns" class="form-label">Grid columns</label>
                            <input type="number" class="form-control" id="quick_pc_columns" name="quick_pc_columns"
                                   value="<?= e($value('quick_pc_columns', '4')) ?>" min="1" max="10">
                        </div>
                        <div class="col-md-3 quick-setting" data-quick-setting>
                            <label for="quick_multimedia_count" class="form-label">Multimedia count</label>
                            <input type="number" class="form-control" id="quick_multimedia_count" name="quick_multimedia_count"
                                   value="<?= e($value('quick_multimedia_count', '1')) ?>" min="0" max="20">
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary"><?= icon('check') ?> <?= $editing ? 'Save changes' : 'Create lab' ?></button>
                        <a href="<?= e(route('admin.labs.index')) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>

                <script>
                    (function () {
                        const toggle = document.querySelector('[data-quick-mode-toggle]');
                        const settings = document.querySelectorAll('[data-quick-setting]');
                        if (!toggle) return;
                        const apply = () => {
                            const quick = toggle.value === 'quick';
                            settings.forEach((el) => { el.hidden = !quick; });
                        };
                        toggle.addEventListener('change', apply);
                        apply();
                    })();
                </script>

                <?php if ($editing): ?>
                    <hr class="my-4">
                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <div>
                            <h2 class="h6 mb-1">Archive Lab</h2>
                        </div>
                        <form method="post" action="<?= e(route('admin.labs.archive', ['id' => $lab['id']])) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Archive this lab?"><?= icon('trash') ?> Archive</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
