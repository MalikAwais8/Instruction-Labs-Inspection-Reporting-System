<?php
/**
 * @var array<string,mixed> $entry
 * @var array<string,mixed> $changes
 */
?>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-secondary">Entry</h2>
                <dl class="row small mb-0">
                    <dt class="col-sm-4">Reference</dt>
                    <dd class="col-sm-8">#<?= e((string) $entry['id']) ?></dd>

                    <dt class="col-sm-4">Timestamp</dt>
                    <dd class="col-sm-8"><?= e(format_datetime($entry['created_at'] ?? null)) ?></dd>

                    <dt class="col-sm-4">Actor</dt>
                    <dd class="col-sm-8">
                        <?= e((string) ($entry['actor_name'] ?? '—')) ?>
                        <?php if (!empty($entry['actor_id'])): ?>
                            <span class="text-secondary">(#<?= e((string) $entry['actor_id']) ?>)</span>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4">Action</dt>
                    <dd class="col-sm-8"><code><?= e((string) $entry['action']) ?></code></dd>

                    <dt class="col-sm-4">Entity</dt>
                    <dd class="col-sm-8">
                        <?= e((string) ($entry['entity_type'] ?? '—')) ?>
                        <?php if (!empty($entry['entity_id'])): ?>
                            #<?= e((string) $entry['entity_id']) ?>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4">Severity</dt>
                    <dd class="col-sm-8"><?= status_badge((string) ($entry['severity'] ?? 'info'), (string) ($entry['severity'] ?? 'info')) ?></dd>

                    <dt class="col-sm-4">Summary</dt>
                    <dd class="col-sm-8"><?= e((string) ($entry['summary'] ?? '')) ?></dd>

                    <dt class="col-sm-4">IP address</dt>
                    <dd class="col-sm-8"><?= e((string) ($entry['ip_address'] ?? '—')) ?></dd>

                    <dt class="col-sm-4">User agent</dt>
                    <dd class="col-sm-8 small text-break"><?= e((string) ($entry['user_agent'] ?? '—')) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-secondary">Recorded changes</h2>
                <?php if ($changes === []): ?>
                    <p class="small text-secondary mb-0">No additional detail was recorded for this entry.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead>
                            <tr>
                                <th scope="col">Key</th>
                                <th scope="col">Value</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($changes as $key => $value): ?>
                                <tr>
                                    <td class="small"><code><?= e((string) $key) ?></code></td>
                                    <td class="small text-break">
                                        <?= e(is_scalar($value) || $value === null ? (string) $value : json_encode($value)) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <a href="<?= e(route('admin.audit.index')) ?>" class="btn btn-sm btn-outline-secondary mt-3">Back to the audit trail</a>
            </div>
        </div>
    </div>
</div>
