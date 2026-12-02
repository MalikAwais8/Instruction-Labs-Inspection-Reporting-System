<?php
/**
 * @var array<int,array<string,mixed>> $labs
 * @var array<string,mixed>|null $lab
 * @var array<int,array<string,mixed>> $rows
 * @var array<int,array<string,mixed>> $activeRows
 * @var int $threshold
 * @var array<int,array<string,mixed>> $users
 * @var string $today
 */
$old = old_input();
$labId = $lab !== null ? (int) $lab['id'] : (int) ($old['lab_id'] ?? 0);
$effectiveFrom = (string) ($old['effective_from'] ?? $today);
$effectiveTo = (string) ($old['effective_to'] ?? '');
$note = (string) ($old['note'] ?? '');

if (isset($old['rows']) && is_array($old['rows'])) {
    $rows = [];
    foreach ($old['rows'] as $oldRow) {
        if (!is_array($oldRow)) {
            continue;
        }
        $rows[] = [
            'user_id'  => (string) ($oldRow['user_id'] ?? ''),
            'pc_start' => (string) ($oldRow['pc_start'] ?? ''),
            'pc_end'   => (string) ($oldRow['pc_end'] ?? ''),
        ];
    }
}

$rows = array_values($rows);
while (count($rows) < 2) {
    $rows[] = ['user_id' => '', 'pc_start' => '', 'pc_end' => ''];
}

$pcCount = $lab !== null ? max(1, (int) ($lab['quick_pc_count'] ?? 40)) : 0;
$renderRow = static function (array $row) use ($users, $pcCount): void {
    ?>
    <div class="row g-2 align-items-end split-row mb-2">
        <div class="col-md-6">
            <label class="form-label small">Executive</label>
            <select class="form-select" name="rows[][user_id]">
                <option value="">Choose an executive…</option>
                <?php foreach ($users as $user): ?>
                    <option value="<?= e((string) $user['id']) ?>"
                        <?= (string) ($row['user_id'] ?? '') === (string) $user['id'] ? 'selected' : '' ?>>
                        <?= e((string) $user['full_name']) ?> (<?= e((string) $user['email']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small">Start PC</label>
            <input type="number" class="form-control" name="rows[][pc_start]" min="1" max="<?= e((string) max(1, $pcCount)) ?>"
                   value="<?= e((string) ($row['pc_start'] ?? '')) ?>" placeholder="1">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small">End PC</label>
            <input type="number" class="form-control" name="rows[][pc_end]" min="1" max="<?= e((string) max(1, $pcCount)) ?>"
                   value="<?= e((string) ($row['pc_end'] ?? '')) ?>" placeholder="<?= e((string) max(1, $pcCount)) ?>">
        </div>
        <div class="col-md-2">
            <button type="button" class="btn btn-outline-danger w-100 split-row-remove" aria-label="Remove row"><?= icon('x') ?> Remove</button>
        </div>
    </div>
    <?php
};
?>
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <div>
        <div class="section-title">Assignments</div>
        <h1 class="h4 mb-1">Split a large quick-mode lab</h1>
        <p class="small text-secondary mb-0">
            Only quick-mode labs with more than <?= e((string) $threshold) ?> PCs can be split.
            Each executive owns one consecutive PC range, and every PC from 1 to the lab total must be covered exactly once.
        </p>
    </div>
    <a href="<?= e(route('admin.assignments.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to assignments</a>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(route('admin.assignments.split')) ?>" class="row g-2 align-items-end">
            <div class="col-md-8">
                <label for="split_lab_id" class="form-label small">Eligible lab</label>
                <select class="form-select" id="split_lab_id" name="lab_id">
                    <option value="">Choose a lab…</option>
                    <?php foreach ($labs as $eligibleLab): ?>
                        <option value="<?= e((string) $eligibleLab['id']) ?>" <?= (int) $eligibleLab['id'] === $labId ? 'selected' : '' ?>>
                            <?= e((string) $eligibleLab['block_code']) ?> · <?= e((string) $eligibleLab['code']) ?>
                            — <?= e((string) $eligibleLab['name']) ?>
                            (<?= e((string) $eligibleLab['quick_pc_count']) ?> PCs)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><?= icon('search') ?> Load lab</button>
            </div>
        </form>
        <?php if ($labs === []): ?>
            <div class="alert alert-secondary small mt-3 mb-0">
                No active quick-mode lab is above the current <?= e((string) $threshold) ?> PC threshold.
                Change the threshold in System settings or the lab's PC count first.
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($lab !== null): ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-semibold"><?= e((string) $lab['block_code']) ?> · <?= e((string) $lab['code']) ?> — <?= e((string) $lab['name']) ?></div>
                        <div class="small text-secondary"><?= e((string) $pcCount) ?> PCs in total</div>
                    </div>
                    <span class="badge text-bg-info">quick mode</span>
                </div>
                <div class="card-body">
                    <form method="post" action="<?= e(route('admin.assignments.split.store')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="lab_id" value="<?= e((string) $lab['id']) ?>">

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label for="split_effective_from" class="form-label">Effective from <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="split_effective_from" name="effective_from"
                                       value="<?= e($effectiveFrom) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label for="split_effective_to" class="form-label">Effective to</label>
                                <input type="date" class="form-control" id="split_effective_to" name="effective_to"
                                       value="<?= e($effectiveTo) ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="split_note" class="form-label">Note</label>
                                <input type="text" class="form-control" id="split_note" name="note" maxlength="255"
                                       value="<?= e($note) ?>" placeholder="Why the lab is split">
                            </div>
                        </div>

                        <div class="alert alert-info small">
                            The existing active whole-lab or overlapping assignment rows for this lab and date range are
                            replaced. Open pending, overdue and reinspection-required work is redistributed to the new
                            ranges; submitted inspections keep their original inspector.
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h2 class="h6 mb-0">PC ranges</h2>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="split-add-row"><?= icon('plus') ?> Add executive</button>
                        </div>

                        <div id="split-rows">
                            <?php foreach ($rows as $row): ?>
                                <?php $renderRow($row); ?>
                            <?php endforeach; ?>
                        </div>

                        <div class="form-text mb-3">
                            Ranges must start at PC 1, be consecutive, and end at PC <?= e((string) $pcCount) ?>.
                            Multimedia belongs to the executive whose range starts at PC 1.
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
                            <button type="submit" class="btn btn-primary"><?= icon('check') ?> Save split assignment</button>
                            <a href="<?= e(route('admin.assignments.index')) ?>" class="btn btn-outline-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-header">Current active assignments</div>
                <div class="card-body">
                    <?php if ($activeRows === []): ?>
                        <p class="small text-secondary mb-0">No active lab assignment covers this lab today.</p>
                    <?php else: ?>
                        <ul class="list-unstyled small mb-0">
                            <?php foreach ($activeRows as $active): ?>
                                <li class="mb-2">
                                    <div class="fw-semibold"><?= e((string) ($active['user_name'] ?? 'Unknown user')) ?></div>
                                    <div class="text-secondary">
                                        <?php if ($active['pc_start'] !== null && $active['pc_end'] !== null): ?>
                                            PCs <?= e((string) $active['pc_start']) ?>–<?= e((string) $active['pc_end']) ?>
                                        <?php else: ?>
                                            Whole lab
                                        <?php endif; ?>
                                        &middot; <?= e((string) $active['effective_from']) ?> → <?= e(($active['effective_to'] ?? '') !== null ? (string) $active['effective_to'] : 'open') ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <template id="split-row-template">
        <?php $renderRow(['user_id' => '', 'pc_start' => '', 'pc_end' => '']); ?>
    </template>

    <script>
        (function () {
            var rows = document.getElementById('split-rows');
            var template = document.getElementById('split-row-template');
            var add = document.getElementById('split-add-row');
            if (!rows || !template || !add) {
                return;
            }
            add.addEventListener('click', function () {
                var fragment = template.content.cloneNode(true);
                rows.appendChild(fragment);
            });
            rows.addEventListener('click', function (event) {
                var button = event.target.closest('.split-row-remove');
                if (!button) {
                    return;
                }
                var all = rows.querySelectorAll('.split-row');
                if (all.length <= 2) {
                    return;
                }
                button.closest('.split-row').remove();
            });
        })();
    </script>
<?php endif; ?>
