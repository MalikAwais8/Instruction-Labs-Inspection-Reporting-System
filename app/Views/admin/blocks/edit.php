<?php
/**
 * @var string $title
 * @var array<string,mixed> $block
 */
?>
<div class="d-flex justify-content-between mb-3">
    <a href="<?= e(route('admin.blocks.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to blocks</a>
</div>
<?php require __DIR__ . '/_form.php'; ?>
