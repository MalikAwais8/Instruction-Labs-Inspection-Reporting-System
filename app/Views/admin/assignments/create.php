<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $users
 * @var array<int,array<string,mixed>> $blocks
 * @var array<int,array<string,mixed>> $labs
 * @var array<int,array<string,mixed>> $splitLabs
 * @var int $splitThreshold
 */
$splitLabs = $splitLabs ?? [];
$splitThreshold = (int) ($splitThreshold ?? 40);
?>
<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="d-flex justify-content-end mb-3">
            <a href="<?= e(route('admin.assignments.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to assignments</a>
        </div>

        <?php if ($splitLabs !== [] && can('assignments.split')): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="get" action="<?= e(route('admin.assignments.split')) ?>" class="row g-2 align-items-end">
                        <div class="col-lg-8">
                            <div class="section-title">Split a large lab</div>
                            <label for="split_create_lab_id" class="form-label small">
                                Share one quick-mode lab above <?= e((string) $splitThreshold) ?> PCs between several executives
                            </label>
                            <select class="form-select" id="split_create_lab_id" name="lab_id" required>
                                <option value="">Choose a lab to split…</option>
                                <?php foreach ($splitLabs as $splitLab): ?>
                                    <option value="<?= e((string) $splitLab['id']) ?>">
                                        <?= e((string) $splitLab['block_code']) ?> · <?= e((string) $splitLab['code']) ?>
                                        — <?= e((string) $splitLab['name']) ?>
                                        (<?= e((string) $splitLab['quick_pc_count']) ?> PCs)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-lg-4">
                            <button type="submit" class="btn btn-outline-primary w-100">
                                <?= icon('desktop') ?> Open split assignment
                            </button>
                        </div>
                        <div class="col-12">
                            <div class="form-text mt-0">
                                A split gives each executive a consecutive PC range and replaces the lab's whole-lab assignment.
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/_form.php'; ?>
