<?php
/** @var string $title */

$old = old_input();
$backUrl = can('checklists.view') ? route('admin.checklists.index') : route('dashboard.index');
?>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e($backUrl) ?>" class="btn btn-sm btn-outline-secondary">Back to templates</a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e(route('admin.checklists.store')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="code" class="form-label">Template code <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="code" name="code" maxlength="50"
                                   value="<?= e((string) ($old['code'] ?? '')) ?>" required
                                   placeholder="e.g. it-lab-standard">
                            <div class="form-text">Lowercase letters, digits and hyphens. Versions share this code.</div>
                        </div>
                        <div class="col-md-7">
                            <label for="name" class="form-label">Template name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" maxlength="150"
                                   value="<?= e((string) ($old['name'] ?? '')) ?>" required
                                   placeholder="e.g. Standard IT Lab Inspection">
                        </div>
                        <div class="col-12">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"
                                      maxlength="255"><?= e((string) ($old['description'] ?? '')) ?></textarea>
                        </div>
                    </div>


                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary"><?= icon('check') ?> Create draft</button>
                        <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
