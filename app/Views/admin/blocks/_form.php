<?php
/**
 * Shared create/edit form for a block.
 *
 * @var array<string,mixed>|null $block
 */
$block = $block ?? null;
$editing = $block !== null;
$action = $editing
    ? route('admin.blocks.update', ['id' => $block['id']])
    : route('admin.blocks.store');
$old = old_input();
$value = static function (string $key, $default = '') use ($block, $old) {
    if ($old !== [] && array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    return $block !== null && $block[$key] !== null ? (string) $block[$key] : (string) $default;
};
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e($action) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="code" class="form-label">Block code <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="code" name="code" maxlength="30"
                                   value="<?= e($value('code')) ?>" required pattern="[A-Z0-9_-]+"
                                   placeholder="e.g. BLOCK-A">
                        </div>
                        <div class="col-md-8">
                            <label for="name" class="form-label">Block name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" maxlength="120"
                                   value="<?= e($value('name')) ?>" required placeholder="e.g. Science Block">
                        </div>

                        <div class="col-md-8">
                            <label for="address" class="form-label">Address / location</label>
                            <input type="text" class="form-control" id="address" name="address" maxlength="255"
                                   value="<?= e($value('address')) ?>" placeholder="Campus map reference">
                        </div>
                        <div class="col-md-4">
                            <label for="sort_order" class="form-label">Sort order</label>
                            <input type="number" class="form-control" id="sort_order" name="sort_order"
                                   value="<?= e($value('sort_order', '0')) ?>" min="0" max="9999">
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"
                                      maxlength="255"><?= e($value('description')) ?></textarea>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_active"
                                       name="is_active" value="1" <?= $value('is_active', '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_active">Active (available for labs and inspections)</label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary"><?= icon('check') ?> <?= $editing ? 'Save changes' : 'Create block' ?></button>
                        <a href="<?= e(route('admin.blocks.index')) ?>" class="btn btn-outline-secondary">Cancel</a>
                        <?php if ($editing): ?>
                            <a href="<?= e(route('admin.blocks.edit', ['id' => $block['id']])) ?>"
                               class="btn btn-link ms-auto text-decoration-none">Reload</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($editing): ?>
                    <hr class="my-4">
                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <div>
                            <h2 class="h6 mb-1">Archive block</h2>
                        </div>
                        <form method="post" action="<?= e(route('admin.blocks.archive', ['id' => $block['id']])) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Archive this block?"><?= icon('trash') ?> Archive</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
