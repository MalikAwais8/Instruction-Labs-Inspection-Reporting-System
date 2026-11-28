<?php
/**
 * @var array<string,mixed> $damage
 * @var array<int,array<string,mixed>> $history
 * @var array<int,array<string,mixed>> $attachments
 */
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><?= e($damage['reference_number']) ?></span>
                <span class="badge bg-<?= $damage['severity'] === 'critical' ? 'danger' : ($damage['severity'] === 'high' ? 'warning' : 'secondary') ?>"><?= e($damage['severity']) ?></span>
            </div>
            <div class="card-body">
                <h5><?= e($damage['title']) ?></h5>
                <div class="text-muted mb-2"><?= e($damage['block_code']) ?> / <?= e($damage['lab_code']) ?> &middot; <?= e($damage['lab_name']) ?></div>
                <p><?= nl2br(e($damage['description'])) ?></p>
                <div class="small text-muted">Reported by <?= e($damage['reporter']) ?> at <?= e($damage['reported_at']) ?></div>
                <div class="mt-2">Status: <span class="badge bg-info"><?= e($damage['status']) ?></span></div>
            </div>
        </div>
        <?php if (!empty($attachments)): ?>
            <div class="card mb-3">
                <div class="card-header">Attachments (<?= count($attachments) ?>)</div>
                <div class="card-body">
                    <div class="damage-attachment-grid">
                        <?php foreach ($attachments as $attachment): ?>
                            <?php
                            $attachmentUrl = route('damage.attachment', [
                                'id'         => $damage['id'],
                                'attachment' => $attachment['id'],
                            ]);
                            ?>
                            <div class="damage-attachment-item">
                                <a href="<?= e($attachmentUrl) ?>" target="_blank" rel="noopener">
                                    <img src="<?= e($attachmentUrl) ?>" alt="<?= e((string) $attachment['original_name']) ?>" loading="lazy">
                                </a>
                                <a class="damage-attachment-name small d-block mt-2" href="<?= e($attachmentUrl) ?>" target="_blank" rel="noopener" title="<?= e((string) $attachment['original_name']) ?>">
                                    <?= e((string) $attachment['original_name']) ?>
                                </a>
                                <a class="small" href="<?= e($attachmentUrl . '?download=1') ?>">Download</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <div class="card">
            <div class="card-header">Status History</div>
            <div class="card-body">
                <ul class="list-unstyled mb-0">
                    <?php foreach ($history as $h): ?>
                        <li class="mb-2 pb-2 border-bottom border-secondary-subtle">
                            <div><strong><?= e($h['to_status']) ?></strong> by <?= e($h['changed_by_name']) ?></div>
                            <div class="small text-muted"><?= e($h['changed_at']) ?><?php if ($h['note']): ?> &middot; <?= e($h['note']) ?><?php endif; ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
    <?php if (can('damage.assign') || can('damage.manage')): ?>
        <div class="col-12 col-lg-4">
            <div class="card">
                <div class="card-header">Update Status</div>
                <div class="card-body">
                    <?php if (can('damage.assign')): ?>
                        <form method="post" action="<?= e(route('damage.assign', ['id' => $damage['id']])) ?>" class="mb-2">
                            <?= csrf_field() ?>
                            <input type="hidden" name="note" value="Assigned for review">
                            <button class="btn btn-outline-light w-100">Assign</button>
                        </form>
                    <?php endif; ?>
                    <?php if (can('damage.manage')): ?>
                        <form method="post" action="<?= e(route('damage.status', ['id' => $damage['id']])) ?>">
                            <?= csrf_field() ?>
                            <div class="mb-3">
                                <select class="form-select" name="status">
                                    <option value="reported" <?= $damage['status']==='reported'?'selected':'' ?>>Reported</option>
                                    <option value="under_review" <?= $damage['status']==='under_review'?'selected':'' ?>>Under Review</option>
                                    <option value="in_progress" <?= $damage['status']==='in_progress'?'selected':'' ?>>In Progress</option>
                                    <option value="resolved" <?= $damage['status']==='resolved'?'selected':'' ?>>Resolved</option>
                                    <option value="closed" <?= $damage['status']==='closed'?'selected':'' ?>>Closed</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <input class="form-control" name="note" placeholder="Note (optional)">
                            </div>
                            <button class="btn btn-primary w-100">Update</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
