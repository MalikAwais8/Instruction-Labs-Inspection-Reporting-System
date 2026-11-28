<?php
/**
 * @var string $title
 * @var array<string,mixed> $assignment
 * @var array<int,array<string,mixed>> $users
 * @var array<int,array<string,mixed>> $blocks
 * @var array<int,array<string,mixed>> $labs
 * @var array<int,array<string,mixed>> $history
 */
$history = $history ?? [];
?>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e(route('admin.assignments.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to assignments</a>
</div>
<?php require __DIR__ . '/_form.php'; ?>

<?php if ($history !== []): ?>
    <div class="card shadow-sm mt-3">
        <div class="card-header d-flex justify-content-between align-items-center gap-2">
            <h2 class="h6 mb-0">Recent requirement reassignments</h2>
            <span class="badge text-bg-secondary"><?= count($history) ?></span>
        </div>
        <div class="card-body">
            <p class="small text-secondary">
                Submitted inspections are not listed here because their inspector never changes.
            </p>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Requirement</th>
                            <th scope="col">Window / lab</th>
                            <th scope="col">Previous executive</th>
                            <th scope="col">New executive</th>
                            <th scope="col">Changed by</th>
                            <th scope="col">When</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $entry): ?>
                            <tr>
                                <td class="text-nowrap">#<?= e((string) ($entry['requirement_id'] ?? '')) ?></td>
                                <td>
                                    <?= e((string) ($entry['period_label'] ?? ('Period #' . ($entry['period_id'] ?? '')))) ?>
                                    <?php if (!empty($entry['lab_code'])): ?>
                                        <span class="text-secondary">· <?= e((string) $entry['lab_code']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($entry['previous_exec_name'] ?? 'Unassigned')) ?></td>
                                <td><?= e((string) ($entry['new_exec_name'] ?? 'Unassigned')) ?></td>
                                <td>
                                    <?= e((string) ($entry['actor_name'] ?? 'System')) ?>
                                    <div class="small text-secondary"><?= e(str_replace('_', ' ', (string) ($entry['event'] ?? ''))) ?></div>
                                </td>
                                <td class="text-nowrap"><?= e(format_datetime($entry['created_at'], 'd/m/Y H:i')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
