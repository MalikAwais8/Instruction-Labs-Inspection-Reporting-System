<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $labs
 */
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card">
            <div class="card-header">Report Damage</div>
            <div class="card-body">
                <form method="post" action="<?= e(route('damage.store')) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Lab</label>
                        <select class="form-select" name="lab_id" required>
                            <?php foreach ($labs as $lab): ?>
                                <option value="<?= e((string)$lab['id']) ?>"><?= e($lab['block_id'] . ' / ' . $lab['code'] . ' - ' . $lab['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input class="form-control" name="title" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Severity</label>
                        <select class="form-select" name="severity">
                            <option value="low">Low</option>
                            <option value="medium" selected>Medium</option>
                            <option value="high">High</option>
                            <option value="critical">Critical</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="5" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="damage-attachments">Attachments <span class="fw-normal text-secondary small">(optional)</span></label>
                        <input class="form-control" id="damage-attachments" type="file" name="attachments[]" accept="image/jpeg,image/png,image/webp" multiple data-damage-attachments>
                        <ul class="list-unstyled small mt-2 mb-0" data-damage-attachment-list></ul>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary" type="submit">Submit Report</button>
                        <a class="btn btn-outline-light" href="<?= e(route('damage.index')) ?>">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
