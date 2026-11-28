<?php
/**
 * @var string $title
 * @var array<string,mixed> $lab
 * @var array<int,array<string,mixed>> $blocks
 */
?>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e(route('admin.labs.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to Labs</a>
</div>
<?php require __DIR__ . '/_form.php'; ?>
