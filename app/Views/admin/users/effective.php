<?php
/**
 * @var array<string,mixed> $user
 * @var array<string,array{effect:string,sources:array<int,string>}> $effective
 * @var array<string,array<string,mixed>> $registry
 * @var array<int,array<string,mixed>> $direct
 */
?>
<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h6 text-uppercase text-secondary">
            Effective permissions of <?= e((string) $user['full_name']) ?>
        </h2>

        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                <tr>
                    <th scope="col">Permission</th>
                    <th scope="col">Name</th>
                    <th scope="col">Effect</th>
                    <th scope="col">Source</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($registry as $code => $definition): ?>
                    <?php $entry = $effective[(string) $code] ?? null; ?>
                    <tr class="<?= $entry === null ? 'table-light' : '' ?>">
                        <td><code><?= e((string) $code) ?></code></td>
                        <td class="small"><?= e((string) $definition['name']) ?></td>
                        <td>
                            <?php if ($entry === null): ?>
                                <span class="badge bg-secondary">none</span>
                            <?php elseif ($entry['effect'] === 'allow'): ?>
                                <span class="badge bg-success">allow</span>
                            <?php else: ?>
                                <span class="badge bg-danger">deny</span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-secondary"><?= e($entry === null ? '—' : implode(', ', $entry['sources'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <a href="<?= e(route('admin.users.show', ['id' => (int) $user['id']])) ?>" class="btn btn-sm btn-outline-secondary">
            Back to the account
        </a>
    </div>
</div>
