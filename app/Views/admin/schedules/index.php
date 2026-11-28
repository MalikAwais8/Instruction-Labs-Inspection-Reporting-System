<?php
/**
 * @var string $title
 * @var array<int,array<string,mixed>> $items
 * @var \App\Support\Paginator $paginator
 * @var int $total
 */
?>
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <h2 class="h5 mb-0">Inspection Schedules</h2>
    <?php if (can('schedules.manage')): ?>
        <a href="<?= e(route('admin.schedules.create')) ?>" class="btn btn-primary">Create Schedule</a>
    <?php endif; ?>
</div>
<p class="small text-secondary mb-2"><?= e((string) $paginator->total()) ?> schedule(s)</p>
<?php if ($items === []): ?>
    <div class="card"><div class="card-body"><p class="text-secondary small mb-0">No schedules yet.</p></div></div>
<?php else: ?>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-dark table-hover mb-0 align-middle">
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>Template</th>
                        <th>Window</th>
                        <th>Active From</th>
                        <th>Active To</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= e($item['name']) ?></td>
                            <td><?= e((string)$item['template_id']) ?></td>
                            <td><?= e((string) (int) ($item['generation_weeks'] ?? 1)) ?> week(s)</td>
                            <td><?= e($item['active_from']) ?></td>
                            <td><?= e($item['active_to'] ?? '-') ?></td>
                            <td><span class="badge bg-<?= (int)$item['is_active'] ? 'success' : 'secondary' ?>"><?= (int)$item['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end"><a class="btn btn-outline-light btn-sm" href="<?= e(route('admin.schedules.show', ['id' => $item['id']])) ?>">Manage</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?= pagination($paginator) ?>
<?php endif; ?>
