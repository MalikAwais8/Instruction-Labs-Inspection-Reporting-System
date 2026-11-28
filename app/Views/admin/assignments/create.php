<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $users
 * @var array<int,array<string,mixed>> $blocks
 * @var array<int,array<string,mixed>> $labs
 */
?>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e(route('admin.assignments.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to assignments</a>
</div>
<?php require __DIR__ . '/_form.php'; ?>
