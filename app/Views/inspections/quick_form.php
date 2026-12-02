<?php
/**
 * @var array<string,mixed> $requirement
 * @var array{pc_start:int,pc_end:int,pc_count:int,pc_columns:int,multimedia_count:int} $quick
 */
$pcStart = (int) ($quick['pc_start'] ?? 1);
$pcEnd = (int) ($quick['pc_end'] ?? ($quick['pc_count'] ?? 40));
$pcCount = (int) ($quick['pc_count'] ?? max(1, $pcEnd - $pcStart + 1));
$columns = (int) ($quick['pc_columns'] ?? 4);
$multimediaCount = (int) ($quick['multimedia_count'] ?? 1);
$pcRangeLabel = $pcStart === $pcEnd ? ('PC ' . $pcStart) : ('PCs ' . $pcStart . '–' . $pcEnd);
$checked = static function (string $key, int $no): string {
    return '<input type="hidden" name="' . $key . '[' . $no . ']" value="0">'
        . '<input class="form-check-input" type="checkbox" name="' . $key . '[' . $no . ']" id="' . $key . '_' . $no . '" value="1" checked>';
};
?>
<div class="row g-4">
    <div class="col-12 col-xl-10 mx-auto">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <div class="text-muted small">Quick Inspection</div>
                        <div class="fw-semibold"><?= e($requirement['period_label']) ?> &middot; <?= e($requirement['block_code']) ?> / <?= e($requirement['lab_code']) ?></div>
                        <div class="text-muted small"><?= e($requirement['lab_name']) ?></div>
                    </div>
                    <div class="text-end">
                        <div class="text-muted small">Assigned share</div>
                        <div class="fw-semibold"><?= e($pcRangeLabel) ?> (<?= $pcCount ?> PCs) &middot; <?= $multimediaCount ?> multimedia</div>
                        <div class="text-muted small"><?= $columns ?> grid columns</div>
                    </div>
                </div>
            </div>
        </div>

        <form method="post" action="<?= e(route('inspections.submit', ['id' => $requirement['id']])) ?>">
            <?= csrf_field() ?>

            <div class="card mb-3">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><?= e($pcRangeLabel) ?></span>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-light" data-quick-all-pc>All PCs operational and powered on</button>
                        <span class="badge text-bg-secondary" data-quick-pc-summary><?= $pcCount ?> operational</span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <div class="quick-grid" style="display:grid;grid-template-columns:repeat(<?= $columns ?>,minmax(180px,1fr));gap:.75rem;min-width:<?= ($columns * 180) ?>px">
                            <?php for ($no = $pcStart; $no <= $pcEnd; $no++): ?>
                                <div class="border border-secondary-subtle rounded p-3 quick-pc-card">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-semibold">PC <?= $no ?></span>
                                        <span class="badge text-bg-secondary" data-quick-pc-state>Operational</span>
                                    </div>
                                    <div class="form-check mb-1">
                                        <?= $checked('pc_ok', $no) ?>
                                        <label class="form-check-label small" for="pc_ok_<?= $no ?>">Operational</label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <?= $checked('pc_power', $no) ?>
                                        <label class="form-check-label small" for="pc_power_<?= $no ?>">Powered on</label>
                                    </div>
                                    <input type="text" class="form-control form-control-sm" name="pc_note[<?= $no ?>]"
                                           maxlength="255" placeholder="Fault note (optional)" aria-label="Note for PC <?= $no ?>">
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($multimediaCount > 0): ?>
                <div class="card mb-3">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span>Multimedia</span>
                        <button type="button" class="btn btn-sm btn-outline-light" data-quick-all-multimedia>All multimedia available</button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php for ($no = 1; $no <= $multimediaCount; $no++): ?>
                                <div class="col-md-6 col-xl-4">
                                    <div class="border border-secondary-subtle rounded p-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-semibold">Multimedia <?= $no ?></span>
                                            <span class="badge text-bg-secondary" data-quick-mm-state>Available</span>
                                        </div>
                                        <div class="form-check mb-2">
                                            <?= $checked('multimedia_ok', $no) ?>
                                            <label class="form-check-label small" for="multimedia_ok_<?= $no ?>">Available</label>
                                        </div>
                                        <input type="text" class="form-control form-control-sm" name="multimedia_note[<?= $no ?>]"
                                               maxlength="255" placeholder="Availability note (optional)" aria-label="Note for multimedia <?= $no ?>">
                                    </div>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-info py-2 small mb-3">No multimedia is configured for this lab. Only the PC grid needs checking.</div>
            <?php endif; ?>

            <div class="card mb-3">
                <div class="card-header">Remarks</div>
                <div class="card-body">
                    <textarea class="form-control" name="remarks" rows="3" placeholder="Optional inspection remarks..."></textarea>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Submit Quick Inspection</button>
                <a href="<?= e(route('inspections.index')) ?>" class="btn btn-outline-light">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const refresh = () => {
            const cards = document.querySelectorAll('.quick-pc-card');
            let good = 0;
            cards.forEach((card) => {
                const no = card.querySelector('input[type="checkbox"][name^="pc_ok["]').id.replace('pc_ok_', '');
                const isOperational = !!document.querySelector('input[name="pc_ok[' + no + ']"]:checked');
                const isPowered = !!document.querySelector('input[name="pc_power[' + no + ']"]:checked');
                const healthy = isOperational && isPowered;
                if (healthy) good++;
                card.classList.toggle('border-danger', !healthy);
                const state = card.querySelector('[data-quick-pc-state]');
                state.textContent = healthy ? 'Operational' : 'Faulty';
                state.className = 'badge ' + (healthy ? 'text-bg-success' : 'text-bg-danger');
            });
            const summary = document.querySelector('[data-quick-pc-summary]');
            if (summary) summary.textContent = good + ' operational of <?= $pcCount ?>';

            document.querySelectorAll('input[type="checkbox"][name^="multimedia_ok["]').forEach((input) => {
                const no = input.id.replace('multimedia_ok_', '');
                const available = !!document.querySelector('input[name="multimedia_ok[' + no + ']"]:checked');
                const card = input.closest('.border');
                const state = card ? card.querySelector('[data-quick-mm-state]') : null;
                if (card) card.classList.toggle('border-danger', !available);
                if (state) {
                    state.textContent = available ? 'Available' : 'Unavailable';
                    state.className = 'badge ' + (available ? 'text-bg-success' : 'text-bg-danger');
                }
            });
        };

        document.querySelectorAll('input[type="checkbox"]').forEach((input) => input.addEventListener('change', refresh));

        const allPc = document.querySelector('[data-quick-all-pc]');
        if (allPc) allPc.addEventListener('click', () => {
            document.querySelectorAll('input[type="checkbox"][name^="pc_ok["], input[type="checkbox"][name^="pc_power["]').forEach((input) => { input.checked = true; });
            refresh();
        });

        const allMultimedia = document.querySelector('[data-quick-all-multimedia]');
        if (allMultimedia) allMultimedia.addEventListener('click', () => {
            document.querySelectorAll('input[type="checkbox"][name^="multimedia_ok["]').forEach((input) => { input.checked = true; });
            refresh();
        });

        refresh();
    })();
</script>
