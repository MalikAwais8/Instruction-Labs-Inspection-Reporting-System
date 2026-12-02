<?php
/**
 * @var array<string,mixed> $inspection
 * @var array<int,array<string,mixed>> $answers
 * @var array<int,array<string,mixed>> $quick_assets
 * @var array<string,mixed>|null $replacement
 * @var bool $is_superseded
 * @var bool $can_request_reinspection
 * @var array<int,array{id:int,name:string,role:string,pc_start:int|null,pc_end:int|null}> $reinspection_candidates
 * @var string|null $reinspection_note
 */
$isQuick = ($inspection['mode'] ?? 'detailed') === 'quick';
$quickAssets = $quick_assets ?? [];
$replacement = $replacement ?? null;
$isSuperseded = (bool) ($is_superseded ?? (($inspection['status'] ?? '') === 'superseded' || $replacement !== null));
$canRequestReinspection = (bool) ($can_request_reinspection ?? false);
$reinspectionCandidates = $reinspection_candidates ?? [];
$reinspectionNote = (string) ($reinspection_note ?? '');
$pcFaults = array_values(array_filter($quickAssets, static fn ($a) => ($a['asset_type'] ?? '') === 'pc'));
$multimediaFaults = array_values(array_filter($quickAssets, static fn ($a) => ($a['asset_type'] ?? '') === 'multimedia'));
$multimediaTotal = (int) ($inspection['quick_multimedia_total'] ?? 0);
?>
<div class="row g-4">
    <div class="col-12 col-lg-10 mx-auto">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <div class="text-muted small">Reference</div>
                        <div class="h5 mb-1"><?= e($inspection['reference_number']) ?></div>
                        <div class="text-muted"><?= e($inspection['block_code']) ?> / <?= e($inspection['lab_code']) ?> &middot; <?= e($inspection['lab_name']) ?></div>
                        <div class="mt-1"><span class="badge text-bg-<?= $isQuick ? 'primary' : 'secondary' ?>"><?= $isQuick ? 'Quick asset check' : 'Detailed checklist' ?></span></div>
                    </div>
                    <div class="text-end">
                        <div class="text-muted small">Submitted</div>
                        <div title="<?= e(format_datetime($inspection['submitted_at'] ?? null, 'M j, Y H:i')) ?>">
                            <?= e(format_datetime($inspection['submitted_at'] ?? null, 'M j, Y H:i')) ?>
                        </div>
                        <div class="mt-1">
                            <span class="badge bg-<?= $inspection['result'] === 'pass' ? 'success' : ($inspection['result'] === 'fail' ? 'danger' : 'warning') ?>"><?= e($inspection['result']) ?></span> &middot; <?= e((string)$inspection['failed_count']) ?> failed
                            <?= submitted_late_badge($inspection['overdue_flag'] ?? 0) ?>
                            <?php if ($isSuperseded): ?>
                                <span class="badge bg-secondary">superseded</span>
                            <?php elseif ((int) ($inspection['reinspection_of_id'] ?? 0) > 0): ?>
                                <span class="badge bg-info text-dark">reinspection</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php if ($replacement !== null): ?>
                    <div class="alert alert-secondary py-2 small mt-3 mb-0">
                        This result was replaced by
                        <a href="<?= e(route('inspections.show', ['id' => $replacement['id']])) ?>"><?= e($replacement['reference_number']) ?></a>.
                        The original answers remain available below for the record.
                    </div>
                <?php endif; ?>
                <?php if (!empty($inspection['remarks'])): ?><div class="mt-3"><div class="text-muted small">Remarks</div><div><?= e($inspection['remarks']) ?></div></div><?php endif; ?>
                <?php if ($canRequestReinspection): ?>
                    <div class="mt-3">
                        <form method="post" action="<?= e(route('inspections.reinspect', ['id' => $inspection['id']])) ?>">
                            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                            <?php if (count($reinspectionCandidates) > 1): ?>
                                <div class="mb-2">
                                    <label for="reinspection_target" class="form-label small mb-1">Reopen this requirement for</label>
                                    <select class="form-select form-select-sm" id="reinspection_target" name="target_user_id" required>
                                        <option value="">Choose an active executive…</option>
                                        <?php foreach ($reinspectionCandidates as $candidate): ?>
                                            <option value="<?= e((string) $candidate['id']) ?>">
                                                <?= e($candidate['name']) ?> — <?= e($candidate['role']) ?><?php
                                                if ($candidate['pc_start'] !== null && $candidate['pc_end'] !== null) {
                                                    echo ' (PCs ' . (int) $candidate['pc_start'] . '–' . (int) $candidate['pc_end'] . ')';
                                                }
                                                ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">
                                        Both the previous inspector and the current lab assignee are active but different.
                                    </div>
                                </div>
                            <?php elseif (count($reinspectionCandidates) === 1): ?>
                                <div class="form-text mb-2">
                                    This reinspection will reopen for
                                    <span class="fw-semibold"><?= e($reinspectionCandidates[0]['name']) ?></span>
                                    (<?= e($reinspectionCandidates[0]['role']) ?><?php
                                    if ($reinspectionCandidates[0]['pc_start'] !== null && $reinspectionCandidates[0]['pc_end'] !== null) {
                                        echo ', PCs ' . (int) $reinspectionCandidates[0]['pc_start'] . '–' . (int) $reinspectionCandidates[0]['pc_end'];
                                    }
                                    ?>).
                                </div>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-outline-warning btn-sm" data-confirm="Request reinspection for this requirement?" data-confirm-title="Confirm reinspection" data-confirm-label="Request reinspection">Request Reinspection</button>
                        </form>
                    </div>
                <?php elseif ($reinspectionNote !== ''): ?>
                    <div class="alert alert-secondary py-2 small mt-3 mb-0"><?= e($reinspectionNote) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isQuick): ?>
            <div class="card mb-3">
                <div class="card-header">Quick Asset Summary</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <div class="text-muted small">Operational PCs / total</div>
                            <div class="h5 mb-0"><?= e((string) ($inspection['quick_pc_ok'] ?? 0)) ?> / <?= e((string) ($inspection['quick_pc_total'] ?? 0)) ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-muted small">Faulty PCs</div>
                            <div class="h5 mb-0 text-<?= (int) ($inspection['quick_pc_faulty'] ?? 0) > 0 ? 'danger' : 'success' ?>"><?= e((string) ($inspection['quick_pc_faulty'] ?? 0)) ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-muted small">Multimedia available / total</div>
                            <div class="h5 mb-0"><?= e((string) ($inspection['quick_multimedia_ok'] ?? 0)) ?> / <?= e((string) $multimediaTotal) ?></div>
                            <?php if ($multimediaTotal === 0): ?>
                                <div class="text-muted small">No multimedia configured</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-3">
                            <div class="text-muted small">Unavailable multimedia</div>
                            <div class="h5 mb-0 text-<?= (int) ($inspection['quick_multimedia_faulty'] ?? 0) > 0 ? 'danger' : 'success' ?>"><?= e((string) ($inspection['quick_multimedia_faulty'] ?? 0)) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Quick Findings</div>
                <div class="card-body">
                    <?php if ($quickAssets === []): ?>
                        <?php if ($multimediaTotal === 0): ?>
                            <p class="text-success small mb-0">All configured PCs were operational and powered on. No multimedia is configured for this lab.</p>
                        <?php else: ?>
                            <p class="text-success small mb-0">All configured PCs were operational and powered on, and all multimedia was available.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-dark table-hover mb-0 align-middle">
                                <thead>
                                <tr>
                                    <th>Asset</th>
                                    <th>Status</th>
                                    <th class="text-center">Powered on</th>
                                    <th>Note</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($quickAssets as $asset): ?>
                                    <tr>
                                        <td><?= e(($asset['asset_type'] === 'pc' ? 'PC ' : 'Multimedia ') . (string) $asset['asset_no']) ?></td>
                                        <td><span class="badge text-bg-danger"><?= e($asset['status']) ?></span></td>
                                        <td class="text-center">
                                            <?php if ($asset['asset_type'] === 'pc'): ?>
                                                <span class="badge text-bg-<?= (int) ($asset['powered_on'] ?? 0) === 1 ? 'success' : 'danger' ?>"><?= (int) ($asset['powered_on'] ?? 0) === 1 ? 'yes' : 'no' ?></span>
                                            <?php else: ?>&mdash;<?php endif; ?>
                                        </td>
                                        <td><?= e($asset['note'] ?? '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header">Checklist Answers</div>
                <div class="card-body">
                    <?php if ($answers === []): ?>
                        <p class="text-secondary small mb-0">No checklist answers were recorded.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-dark table-hover mb-0 align-middle">
                                <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Item</th>
                                    <th>Group</th>
                                    <th class="text-center">Response</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($answers as $a): ?>
                                    <tr>
                                        <td><?= e($a['item_code_snapshot']) ?></td>
                                        <td><?= e($a['item_prompt_snapshot']) ?></td>
                                        <td><?= e($a['group_snapshot'] ?? '-') ?></td>
                                        <td class="text-center"><span class="badge bg-<?= $a['response'] === 'yes' ? 'success' : ($a['response'] === 'no' ? 'danger' : 'secondary') ?>"><?= e(strtoupper($a['response'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="mt-3"><a href="<?= e(route('inspections.index')) ?>" class="btn btn-outline-light">Back to Inspections</a></div>
    </div>
</div>
