<?php
/**
 * @var array<string,mixed> $user
 * @var array<string,mixed> $stats
 * @var array<string,mixed> $org
 * @var bool $showOrg
 * @var bool $executiveOnly
 * @var array<int,array<string,mixed>> $recentInspections
 * @var array<int,array<string,mixed>> $actionQueue
 * @var array<int,array<string,mixed>> $missedRequirements
 * @var array<string,mixed> $charts
 * @var bool $canStartInspections
 */
$outstandingUrl = can('reports.view')
    ? route('reports.outstanding')
    : (can('inspections.view_all') ? route('admin.inspections.index') : route('inspections.index'));
// The overdue badge opens a session-bound preset so the URL carries no
// filter values and the register starts on overdue rows only.
$overdueUrl = can('reports.generate') ? route('reports.outstanding.overdue') : $outstandingUrl;
$missedUrl = can('reports.generate')
    ? route('reports.outstanding.missed')
    : (can('inspections.view_all') ? route('admin.inspections.index') : route('inspections.index'));
$uid = (int) ($user['id'] ?? 0);
$canViewAnyInspection = can('inspections.view_all');

$myOverdue = (int) ($stats['my_overdue'] ?? 0);
$myReinspection = (int) ($stats['my_reinspection'] ?? 0);
$myMissed = (int) ($stats['my_missed'] ?? 0);
$myClaimable = (int) ($stats['claimable'] ?? 0);
$openDamage = (int) ($stats['open_damage'] ?? 0);
$orgOverdue = (int) ($org['requirements_overdue'] ?? 0);
$orgMissed = (int) ($org['requirements_missed'] ?? 0);
$orgUnassigned = (int) ($org['requirements_unassigned'] ?? 0);
$orgCriticalDamage = (int) ($org['damage_critical'] ?? 0);
?>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">
                    <?= $showOrg ? 'Open requirements' : 'My open tasks' ?>
                </p>
                <p class="h3 mb-1"><?= e((string) ($showOrg ? ($org['requirements_open'] ?? 0) : ($stats['my_open'] ?? 0))) ?></p>
                <div class="d-flex flex-wrap gap-1 align-items-center mt-2">
                    <?php if ($showOrg): ?>
                        <?php if ($orgOverdue > 0): ?>
                            <a class="badge bg-warning text-dark text-decoration-none" href="<?= e($overdueUrl) ?>"><?= e((string) $orgOverdue) ?> overdue</a>
                        <?php endif; ?>
                        <?php if ($orgUnassigned > 0): ?>
                            <a class="badge bg-secondary text-decoration-none" href="<?= e($outstandingUrl) ?>"><?= e((string) $orgUnassigned) ?> unassigned</a>
                        <?php endif; ?>
                        <?php if ($orgOverdue === 0 && $orgUnassigned === 0): ?>
                            <span class="small text-success">Nothing overdue or unassigned</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($myOverdue > 0): ?>
                            <a class="badge bg-warning text-dark text-decoration-none" href="<?= e(route('inspections.index')) ?>"><?= e((string) $myOverdue) ?> overdue</a>
                        <?php endif; ?>
                        <?php if ($myClaimable > 0): ?>
                            <a class="badge bg-info text-dark text-decoration-none" href="<?= e(route('inspections.index')) ?>"><?= e((string) $myClaimable) ?> claimable</a>
                        <?php endif; ?>
                        <?php if ($myOverdue === 0 && $myClaimable === 0): ?>
                            <span class="small text-success">All open work is on time</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">
                    <?= $showOrg ? 'Missed requirements' : 'My missed requirements' ?>
                </p>
                <p class="h3 mb-1"><?= e((string) ($showOrg ? $orgMissed : $myMissed)) ?></p>
                <div class="d-flex flex-wrap gap-1 align-items-center mt-2">
                    <?php if ($showOrg): ?>
                        <?php if ($orgMissed > 0): ?>
                            <a class="badge bg-danger text-decoration-none" href="<?= e($missedUrl) ?>">missed</a>
                        <?php endif; ?>
                        <span class="small text-secondary">Past their period without submission</span>
                    <?php else: ?>
                        <?php if ($myReinspection > 0): ?>
                            <span class="badge bg-info text-dark"><?= e((string) $myReinspection) ?> reinspection request<?= $myReinspection === 1 ? '' : 's' ?></span>
                        <?php endif; ?>
                        <?php if ($myMissed > 0): ?>
                            <a class="badge bg-danger text-decoration-none" href="<?= e($missedUrl) ?>"><?= e((string) $myMissed) ?> closed slot<?= $myMissed === 1 ? '' : 's' ?></a>
                        <?php endif; ?>
                        <?php if ($myReinspection === 0 && $myMissed === 0): ?>
                            <span class="small text-success">Nothing missed</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1"><?= $executiveOnly ? 'My open damage' : 'Open damage' ?></p>
                <p class="h3 mb-1"><?= e((string) $openDamage) ?></p>
                <div class="d-flex flex-wrap gap-1 align-items-center mt-2">
                    <?php if ($showOrg && $orgCriticalDamage > 0): ?>
                        <a class="badge bg-danger text-decoration-none" href="<?= e(route('damage.index')) ?>"><?= e((string) $orgCriticalDamage) ?> high/critical</a>
                    <?php endif; ?>
                    <?php if ($openDamage > 0): ?>
                        <span class="small text-secondary">Reported, under review or in progress</span>
                    <?php else: ?>
                        <span class="small text-success">No open damage</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">
                    <?= $showOrg ? 'Submitted last 7 days' : 'My submissions' ?>
                </p>
                <p class="h3 mb-1"><?= e((string) ($showOrg ? ($org['inspections_week'] ?? 0) : ($stats['my_submitted'] ?? 0))) ?></p>
                <p class="small text-secondary mb-0">
                    <?php if ($showOrg): ?>
                        <?= $org['pass_rate_30d'] !== null ? e((string) $org['pass_rate_30d']) . '% pass rate (30d)' : 'no inspections in last 30 days' ?>
                    <?php else: ?>
                        <?= e((string) ($stats['my_submitted_month'] ?? 0)) ?> this month
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>
</div>

<?= \App\Support\View::partial('dashboard.charts', ['charts' => $charts]) ?>

<?php if ($actionQueue !== [] || (!$showOrg && $missedRequirements !== [])): ?>
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h2 class="h6 text-uppercase text-secondary mb-0"><?= $actionQueue === [] ? 'My missed requirements' : 'My action queue' ?></h2>
                    <?php if ($actionQueue !== []): ?>
                        <a href="<?= e(route('inspections.index')) ?>" class="small text-decoration-none">All inspections</a>
                    <?php endif; ?>
                </div>

                <?php if ($actionQueue !== []): ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th scope="col">Due</th>
                                <th scope="col">Lab</th>
                                <th scope="col">Period</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-end">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($actionQueue as $requirement): ?>
                                <tr>
                                    <td class="text-nowrap small"><?= e(format_datetime($requirement['due_at'] ?? null, 'M j, H:i')) ?></td>
                                    <td>
                                        <span class="small text-secondary"><?= e((string) ($requirement['block_code'] ?? '')) ?></span><br>
                                        <?= e((string) ($requirement['lab_name'] ?? $requirement['lab_code'] ?? '')) ?>
                                    </td>
                                    <td class="small text-secondary"><?= e((string) ($requirement['period_label'] ?? '')) ?></td>
                                    <td><?= status_badge((string) ($requirement['status'] ?? 'pending')) ?></td>
                                    <td class="text-end">
                                        <?php if ($canStartInspections && (int) ($requirement['can_start'] ?? 0) === 1): ?>
                                            <a class="btn btn-sm btn-primary" href="<?= e(route('inspections.start', ['id' => $requirement['id']])) ?>">Start</a>
                                        <?php else: ?>
                                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(route('inspections.index')) ?>">View</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if (!$showOrg && $missedRequirements !== []): ?>
                    <div class="mt-4 pt-3 border-top">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <h3 class="h6 text-uppercase text-secondary mb-0"><?= $actionQueue === [] ? 'Closed slots' : 'My missed requirements' ?></h3>
                            <span class="badge bg-danger"><?= e((string) count($missedRequirements)) ?> shown</span>
                        </div>
                        <p class="small text-secondary mb-3">
                            These slots closed before submission. They remain visible for the record and are not available again for reinspection.
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                <tr>
                                    <th scope="col">Due</th>
                                    <th scope="col">Lab</th>
                                    <th scope="col">Period</th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="text-end">Outcome</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($missedRequirements as $requirement): ?>
                                    <tr>
                                        <td class="text-nowrap small"><?= e(format_datetime($requirement['due_at'] ?? null, 'M j, H:i')) ?></td>
                                        <td>
                                            <span class="small text-secondary"><?= e((string) ($requirement['block_code'] ?? '')) ?></span><br>
                                            <?= e((string) ($requirement['lab_name'] ?? $requirement['lab_code'] ?? '')) ?>
                                        </td>
                                        <td class="small text-secondary"><?= e((string) ($requirement['period_label'] ?? '')) ?></td>
                                        <td><?= status_badge('missed') ?></td>
                                        <td class="text-end small text-secondary">Not available</td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h2 class="h6 text-uppercase text-secondary mb-0">
                        <?= $showOrg ? 'Recent inspections' : 'My recent inspections' ?>
                    </h2>
                    <a href="<?= e(route('inspections.index')) ?>" class="small text-decoration-none">View all</a>
                </div>

                <?php if ($recentInspections === []): ?>
                    <p class="small text-secondary mb-0">No submitted inspections to show yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th scope="col">Reference</th>
                                <th scope="col">Date</th>
                                <th scope="col">Lab</th>
                                <?php if ($showOrg): ?><th scope="col">Inspector</th><?php endif; ?>
                                <th scope="col">Result</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentInspections as $inspection): ?>
                                <tr>
                                    <td>
                                        <?php if ($canViewAnyInspection || (int) ($inspection['inspector_id'] ?? 0) === $uid): ?>
                                            <a href="<?= e(route('inspections.show', ['id' => $inspection['id']])) ?>" class="text-decoration-none">
                                                <?= e((string) ($inspection['reference_number'] ?? '')) ?>
                                            </a>
                                        <?php else: ?>
                                            <?= e((string) ($inspection['reference_number'] ?? '')) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap small"><?= e(format_date($inspection['inspection_date'] ?? null)) ?></td>
                                    <td>
                                        <span class="small text-secondary"><?= e((string) ($inspection['block_code'] ?? '')) ?></span><br>
                                        <?= e((string) ($inspection['lab_code'] ?? '')) ?>
                                    </td>
                                    <?php if ($showOrg): ?>
                                        <td class="small"><?= e((string) ($inspection['inspector_name'] ?? '—')) ?></td>
                                    <?php endif; ?>
                                    <td><?= status_badge((string) ($inspection['result'] ?? 'pass')) ?><?= submitted_late_badge($inspection['overdue_flag'] ?? 0) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

