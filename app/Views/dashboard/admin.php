<?php
/**
 * @var array<string,int> $counts
 * @var array<string,mixed> $ops
 * @var array<int,array<string,mixed>> $recentAudit
 * @var array<string,mixed> $charts
 * @var string|null $databaseVersion
 */
$damageBySeverity = $ops['damage_by_severity'] ?? ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
$severityTotal = array_sum($damageBySeverity);
$canViewAnyInspection = can('inspections.view_all');
?>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">Open requirements</p>
                <p class="h3 mb-1"><?= e((string) ($ops['requirements_open'] ?? 0)) ?></p>
                <p class="small text-secondary mb-0"><?= e((string) ($ops['requirements_overdue'] ?? 0)) ?> overdue</p>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">Missed requirements</p>
                <p class="h3 mb-1"><?= e((string) ($ops['requirements_missed'] ?? 0)) ?></p>
                <p class="small text-secondary mb-0"><?= e((string) ($ops['requirements_unassigned'] ?? 0)) ?> open unassigned</p>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">Open damage</p>
                <p class="h3 mb-1"><?= e((string) ($ops['damage_open'] ?? 0)) ?></p>
                <p class="small text-secondary mb-0"><?= e((string) ($ops['damage_critical'] ?? 0)) ?> high / critical</p>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">Submitted today</p>
                <p class="h3 mb-1"><?= e((string) ($ops['inspections_today'] ?? 0)) ?></p>
                <p class="small text-secondary mb-0"><?= e((string) ($ops['inspections_week'] ?? 0)) ?> in last 7 days</p>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <p class="text-uppercase small text-secondary mb-1">Accounts</p>
                <p class="h3 mb-1"><?= e((string) $counts['users']) ?></p>
                <p class="small text-secondary mb-0"><?= e((string) $counts['activeUsers']) ?> active</p>
            </div>
        </div>
    </div>
</div>

<?= \App\Support\View::partial('dashboard.charts', ['charts' => $charts]) ?>

<div class="row g-4 mb-4">
    <div class="col-xl-7">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h6 text-uppercase text-secondary mb-0">Requirements by block</h2>
                    </div>
                    <?php if (can('reports.view')): ?>
                        <a href="<?= e(route('reports.block')) ?>" class="small text-decoration-none">Block report</a>
                    <?php endif; ?>
                </div>

                <?php if (($ops['by_block'] ?? []) === []): ?>
                    <p class="small text-secondary mb-0">No blocks currently have open or outstanding requirements.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th scope="col">Block</th>
                                <th scope="col" class="text-end">Open</th>
                                <th scope="col" class="text-end">Overdue</th>
                                <th scope="col" class="text-end">Missed</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($ops['by_block'] as $block): ?>
                                <tr>
                                    <td>
                                        <span class="fw-semibold"><?= e((string) $block['code']) ?></span>
                                        <span class="small text-secondary"><?= e((string) $block['name']) ?></span>
                                    </td>
                                    <td class="text-end"><?= e((string) ($block['open_count'] ?? 0)) ?></td>
                                    <td class="text-end">
                                        <?php if ((int) ($block['overdue_count'] ?? 0) > 0): ?>
                                            <span class="badge bg-warning text-dark"><?= e((string) $block['overdue_count']) ?></span>
                                        <?php else: ?>
                                            <span class="text-secondary">0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ((int) ($block['missed_count'] ?? 0) > 0): ?>
                                            <span class="badge bg-danger"><?= e((string) $block['missed_count']) ?></span>
                                        <?php else: ?>
                                            <span class="text-secondary">0</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h2 class="h6 text-uppercase text-secondary mb-0">Open damage by severity</h2>
                    <a href="<?= e(route('damage.index')) ?>" class="small text-decoration-none">Damage register</a>
                </div>

                <?php if ($severityTotal === 0): ?>
                    <p class="small text-secondary mb-0">No open damage reports.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach (['critical', 'high', 'medium', 'low'] as $severity): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span><?= status_badge($severity) ?></span>
                                <span class="fw-semibold"><?= e((string) ($damageBySeverity[$severity] ?? 0)) ?></span>
                            </li>
                        <?php endforeach; ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0 border-bottom-0">
                            <span class="small text-secondary">Total open</span>
                            <span class="fw-semibold"><?= e((string) $severityTotal) ?></span>
                        </li>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <?php if (can('audit.view')): ?>
    <div class="col-xl-7">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h2 class="h6 text-uppercase text-secondary mb-0">Recent audit entries</h2>
                    <?php if (can('audit.view')): ?>
                        <a href="<?= e(route('admin.audit.index')) ?>" class="small text-decoration-none">Audit trail</a>
                    <?php endif; ?>
                </div>

                <?php if ($recentAudit === []): ?>
                    <p class="small text-secondary mb-0">No audit entries are visible to your account.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th scope="col">When</th>
                                <th scope="col">Actor</th>
                                <th scope="col">Action</th>
                                <th scope="col">Summary</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentAudit as $entry): ?>
                                <tr>
                                    <td class="text-nowrap small"><?= e(format_datetime($entry['created_at'] ?? null)) ?></td>
                                    <td class="small"><?= e((string) ($entry['actor_name'] ?? '—')) ?></td>
                                    <td><code class="small"><?= e((string) ($entry['action'] ?? '')) ?></code></td>
                                    <td class="small"><?= e((string) ($entry['summary'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-xl-5">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-secondary mb-3">System snapshot</h2>
                <ul class="list-unstyled small mb-0">
                    <li class="d-flex justify-content-between border-bottom py-2">
                        <span>Audit entries today</span>
                        <span class="fw-semibold"><?= e((string) $counts['auditToday']) ?></span>
                    </li>
                    <li class="d-flex justify-content-between border-bottom py-2">
                        <span>Pass rate (last 30 days)</span>
                        <span class="fw-semibold"><?= $ops['pass_rate_30d'] !== null ? e((string) $ops['pass_rate_30d']) . '%' : '—' ?></span>
                    </li>
                    <li class="d-flex justify-content-between border-bottom py-2">
                        <span>Roles defined</span>
                        <span class="fw-semibold"><?= e((string) $counts['roles']) ?></span>
                    </li>
                    <li class="d-flex justify-content-between border-bottom py-2">
                        <span>Active system owners</span>
                        <span class="fw-semibold"><?= e((string) $counts['owners']) ?></span>
                    </li>
                    <li class="d-flex justify-content-between border-bottom py-2">
                        <span>Database</span>
                        <code><?= e((string) ($databaseVersion ?? 'unavailable')) ?></code>
                    </li>
                    <li class="d-flex justify-content-between border-bottom py-2">
                        <span>PHP</span>
                        <code><?= e(PHP_VERSION) ?></code>
                    </li>
                    <li class="d-flex justify-content-between py-2">
                        <span>Timezone</span>
                        <code><?= e((string) config('app.timezone', 'Asia/Karachi')) ?></code>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h6 text-uppercase text-secondary mb-0">Recent inspections</h2>
            <a href="<?= e(route('inspections.index')) ?>" class="small text-decoration-none">View all</a>
        </div>

        <?php if (($ops['recent_inspections'] ?? []) === []): ?>
            <p class="small text-secondary mb-0">No submitted inspections to show yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Date</th>
                        <th scope="col">Block</th>
                        <th scope="col">Lab</th>
                        <th scope="col">Inspector</th>
                        <th scope="col">Result</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ops['recent_inspections'] as $inspection): ?>
                        <tr>
                            <td>
                                <?php if ($canViewAnyInspection): ?>
                                    <a href="<?= e(route('inspections.show', ['id' => $inspection['id']])) ?>" class="text-decoration-none">
                                        <?= e((string) ($inspection['reference_number'] ?? '')) ?>
                                    </a>
                                <?php else: ?>
                                    <?= e((string) ($inspection['reference_number'] ?? '')) ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap small"><?= e(format_date($inspection['inspection_date'] ?? null)) ?></td>
                            <td class="small"><?= e((string) ($inspection['block_code'] ?? '')) ?></td>
                            <td class="small"><?= e((string) ($inspection['lab_code'] ?? '')) ?></td>
                            <td class="small"><?= e((string) ($inspection['inspector_name'] ?? '—')) ?></td>
                            <td><?= status_badge((string) ($inspection['result'] ?? 'pass')) ?><?= submitted_late_badge($inspection['overdue_flag'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
