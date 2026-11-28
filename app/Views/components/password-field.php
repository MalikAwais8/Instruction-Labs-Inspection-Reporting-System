<?php
/**
 * Reusable password input with a show/hide control.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $autocomplete
 * @var bool $required
 * @var int|null $minLength
 * @var string $help
 */
$required = $required ?? true;
$autocomplete = $autocomplete ?? 'new-password';
$minLength = $minLength ?? null;
$help = $help ?? '';
?>
<div class="mb-3">
    <label for="<?= e($id) ?>" class="form-label"><?= e($label) ?></label>
    <div class="input-group">
        <input type="password" class="form-control" id="<?= e($id) ?>" name="<?= e($name) ?>"
               <?= $required ? 'required' : '' ?>
               <?= $minLength !== null ? 'minlength="' . e((string) $minLength) . '"' : '' ?>
               autocomplete="<?= e($autocomplete) ?>">
        <button type="button" class="btn btn-outline-secondary password-toggle"
                data-toggle-password="<?= e($id) ?>"
                aria-label="Show password" aria-pressed="false" title="Show password">
            <?= icon('eye') ?>
        </button>
    </div>
    <?php if ($help !== ''): ?>
        <div class="form-text"><?= e($help) ?></div>
    <?php endif; ?>
</div>
