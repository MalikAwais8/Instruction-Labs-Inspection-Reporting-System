<?php
/**
 * Role-scoped dashboard analytics. Canvas charts receive their data as JSON on
 * the canvas element; the lab workload table is rendered server-side. Both
 * keep the CSP rule of script-src 'self' with no inline scripts.
 *
 * @var array<string,mixed> $charts
 */
$chartItems = (array) ($charts['items'] ?? []);
$chartScope = (string) ($charts['scope'] ?? 'personal');
$chartHeading = (string) ($heading ?? ($charts['heading'] ?? 'Dashboard analytics'));
$chartDescription = (string) ($description ?? ($charts['description'] ?? ''));
?>
<section class="card shadow-sm mb-4" aria-labelledby="dashboard-charts-heading" data-chart-scope="<?= e($chartScope) ?>">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h6 text-uppercase text-secondary mb-0" id="dashboard-charts-heading"><?= e($chartHeading) ?></h2>
                <?php if ($chartDescription !== ''): ?>
                    <p class="small text-secondary mb-0 mt-1"><?= e($chartDescription) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($chartItems === []): ?>
            <p class="small text-secondary mb-0">No chart data is available for this scope yet.</p>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($chartItems as $chart): ?>
                    <?php
                    $chartId = (string) ($chart['id'] ?? 'dashboard-chart-' . uniqid());
                    $chartKey = (string) ($chart['key'] ?? $chartId);
                    $chartType = (string) ($chart['type'] ?? 'bar');
                    $chartIsTable = $chartType === 'table';
                    $chartColumns = array_values((array) ($chart['columns'] ?? []));
                    $chartRows = array_values((array) ($chart['rows'] ?? []));
                    if (!$chartIsTable):
                        $chartPayloadData = [
                            'type'   => $chartType,
                            'labels' => array_values((array) ($chart['labels'] ?? [])),
                            'values' => array_values((array) ($chart['values'] ?? [])),
                            'colors' => array_values((array) ($chart['colors'] ?? [])),
                        ];
                        if (isset($chart['series']) && is_array($chart['series'])) {
                            $chartPayloadData['series'] = array_values(array_map(
                                static fn (array $series): array => [
                                    'label'  => (string) ($series['label'] ?? ''),
                                    'values' => array_values((array) ($series['values'] ?? [])),
                                    'color'  => (string) ($series['color'] ?? '#5fa8ff'),
                                ],
                                $chart['series']
                            ));
                        }
                        $chartPayload = json_encode(
                            $chartPayloadData,
                            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                        );
                    endif;
                    ?>
                    <div class="<?= $chartIsTable ? 'col-12' : 'col-lg-6' ?>">
                        <div class="chart-card h-100">
                            <h3 class="chart-title"><?= e((string) ($chart['title'] ?? 'Chart')) ?></h3>
                            <?php if (($chart['note'] ?? '') !== ''): ?>
                                <p class="small text-secondary mb-2 mt-n2"><?= e((string) $chart['note']) ?></p>
                            <?php endif; ?>
                            <?php if ($chartIsTable): ?>
                                <div class="table-responsive chart-table-viewport"
                                     data-chart-key="<?= e($chartKey) ?>"
                                     data-chart-table="<?= e($chartKey) ?>">
                                    <table class="table table-sm table-hover align-middle mb-0 dashboard-workload-table"
                                           aria-label="<?= e((string) ($chart['title'] ?? 'Dashboard table')) ?>">
                                        <thead>
                                            <tr>
                                                <?php foreach ($chartColumns as $column): ?>
                                                    <?php
                                                    $column = (array) $column;
                                                    $columnKey = (string) ($column['key'] ?? '');
                                                    $columnClasses = [];
                                                    if ($columnKey === 'workload') {
                                                        $columnClasses[] = 'workload-heading';
                                                    }
                                                    if (in_array($columnKey, ['open', 'overdue', 'missed'], true)) {
                                                        $columnClasses[] = 'text-center';
                                                    }
                                                    ?>
                                                    <th scope="col"<?= $columnClasses !== [] ? ' class="' . e(implode(' ', $columnClasses)) . '"' : '' ?>>
                                                        <?= e((string) ($column['label'] ?? '')) ?>
                                                    </th>
                                                <?php endforeach; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if ($chartRows === []): ?>
                                                <tr>
                                                    <td colspan="<?= max(1, count($chartColumns)) ?>" class="text-center text-secondary small py-4">
                                                        No active labs.
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($chartRows as $rowIndex => $row): ?>
                                                    <?php
                                                    $row = (array) $row;
                                                    $workload = max(0, (int) ($row['workload'] ?? 0));
                                                    $open = max(0, (int) ($row['open'] ?? 0));
                                                    $overdue = max(0, (int) ($row['overdue'] ?? 0));
                                                    $missed = max(0, (int) ($row['missed'] ?? 0));
                                                    $onTrack = max(0, (int) ($row['on_track'] ?? 0));
                                                    $onTrackPercent = max(0, min(100, (float) ($row['on_track_percent'] ?? 0)));
                                                    $overduePercent = max(0, min(100, (float) ($row['overdue_percent'] ?? 0)));
                                                    $missedPercent = max(0, min(100, (float) ($row['missed_percent'] ?? 0)));
                                                    $openPercent = $workload > 0 ? ($open * 100) / $workload : 0.0;
                                                    $totalPercent = $workload > 0 ? 100 : 0;
                                                    $mixLabel = sprintf(
                                                        'Open %d (%d on track + %d overdue) · %d missed',
                                                        $open,
                                                        $onTrack,
                                                        $overdue,
                                                        $missed
                                                    );
                                                    $labLabel = (string) ($row['label'] ?? '—');
                                                    ?>
                                                    <tr>
                                                        <td class="text-secondary small fw-semibold"><?= $rowIndex + 1 ?></td>
                                                        <td class="workload-lab" title="<?= e($labLabel) ?>"><?= e($labLabel) ?></td>
                                                        <td class="workload-total">
                                                            <div class="d-flex align-items-center gap-2">
                                                                <span class="fw-semibold"><?= $workload ?></span>
                                                                <span class="workload-mix-bar" role="img"
                                                                      aria-label="<?= e($mixLabel) ?>"
                                                                      title="<?= e($mixLabel) ?>">
                                                                    <span class="workload-mix-segment workload-mix-segment--ontrack"
                                                                          style="width: <?= $onTrackPercent ?>%"></span>
                                                                    <span class="workload-mix-segment workload-mix-segment--overdue"
                                                                          style="width: <?= $overduePercent ?>%"></span>
                                                                    <span class="workload-mix-segment workload-mix-segment--missed"
                                                                          style="width: <?= $missedPercent ?>%"></span>
                                                                </span>
                                                                <span class="workload-percent small text-secondary"><?= $totalPercent ?>%</span>
                                                            </div>
                                                            <div class="workload-mix-key small mt-1"
                                                                 aria-label="Open share, then on track, overdue, missed">
                                                                <span class="workload-open-share">Open <?= number_format($openPercent, 1, '.', '') ?>%</span>
                                                                <span class="text-secondary">·</span>
                                                                <span class="workload-key-item workload-key-item--ontrack"><?= number_format($onTrackPercent, 1, '.', '') ?>%</span>
                                                                <span class="text-secondary">/</span>
                                                                <span class="workload-key-item workload-key-item--overdue"><?= number_format($overduePercent, 1, '.', '') ?>%</span>
                                                                <span class="text-secondary">/</span>
                                                                <span class="workload-key-item workload-key-item--missed"><?= number_format($missedPercent, 1, '.', '') ?>%</span>
                                                            </div>
                                                        </td>
                                                        <td class="text-center"><?= $open ?></td>
                                                        <td class="text-center<?= $overdue > 0 ? ' text-warning' : '' ?>"><?= $overdue ?></td>
                                                        <td class="text-center<?= $missed > 0 ? ' text-danger' : '' ?>"><?= $missed ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="chart-canvas-wrap">
                                    <canvas id="<?= e($chartId) ?>" data-chart-key="<?= e($chartKey) ?>"
                                            data-chart="<?= e((string) $chartPayload) ?>" role="img"
                                            aria-label="<?= e((string) ($chart['title'] ?? 'Dashboard chart')) ?>"></canvas>
                                    <p class="chart-fallback small text-secondary d-none mb-0">
                                        Charts are unavailable in this browser. The figures remain in the dashboard cards.
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
