<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $templates
 */
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card">
            <div class="card-header">Create Schedule</div>
            <div class="card-body">
                <form method="post" action="<?= e(route('admin.schedules.store')) ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Schedule Name</label>
                        <input class="form-control" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Checklist Template</label>
                        <select class="form-select" name="template_id" required>
                            <?php foreach ($templates as $t): ?>
                                <option value="<?= e((string)$t['id']) ?>"><?= e($t['code'] . ' v' . $t['version'] . ' - ' . $t['name']) ?> (<?= e($t['status']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="generation_weeks">How long is this schedule for?</label>
                        <select class="form-select" id="generation_weeks" name="generation_weeks" required>
                            <option value="1" selected>1 week (start week only)</option>
                            <option value="2">2 weeks</option>
                            <option value="3">3 weeks</option>
                            <option value="4">4 weeks (about a month)</option>
                        </select>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Active From</label>
                            <input type="date" class="form-control" name="active_from" value="<?= e(gmdate('Y-m-d')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Active To (optional)</label>
                            <input type="date" class="form-control" name="active_to">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3"></textarea>
                    </div>
                    <div class="mb-3 form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" checked id="is_active">
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                        <button class="btn btn-primary" type="submit">Create schedule</button>
                        <a class="btn btn-outline-secondary" href="<?= e(can('schedules.view') ? route('admin.schedules.index') : route('dashboard.index')) ?>">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
