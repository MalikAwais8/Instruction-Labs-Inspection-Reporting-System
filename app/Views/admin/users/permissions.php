<?php
/**
 * @var array<string,mixed> $user
 * @var array<string,array<string,mixed>> $registry
 * @var array<string,array<string,mixed>> $direct
 * @var array<string,array{effect:string,sources:array<int,string>}> $effective
 */
$userId = (int) $user['id'];

$groups = [];
foreach ($registry as $code => $definition) {
    $groups[(string) $definition['group']][$code] = $definition;
}
?>
<div class="card shadow-sm mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="h6 text-uppercase text-secondary mb-1">Delegated administration</h2>
        </div>
        <a href="<?= e(route('admin.users.show', ['id' => $userId])) ?>" class="btn btn-sm btn-outline-secondary">Back to the account</a>
    </div>
</div>

<?php foreach ($groups as $group => $definitions): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h3 class="h6 text-uppercase text-secondary"><?= e(ucfirst(str_replace('_', ' ', (string) $group))) ?></h3>
            <div class="table-responsive">
                <table class="table table-sm table-fixed align-middle mb-0 w-100" style="min-width:720px">
                    <colgroup>
                        <col style="width:42%">
                        <col style="width:15%">
                        <col style="width:18%">
                        <col style="width:25%">
                    </colgroup>
                    <thead>
                    <tr>
                        <th scope="col">Permission</th>
                        <th scope="col">Effective</th>
                        <th scope="col">Direct entry</th>
                        <th scope="col" class="text-end">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($definitions as $code => $definition): ?>
                        <?php
                        $direct = $direct[(string) $code] ?? null;
                        $effect = $effective[(string) $code]['effect'] ?? 'none';
                        $isOwnerOnly = !empty($definition['owner_only']);
                        ?>
                        <tr>
                            <td>
                                <code><?= e((string) $code) ?></code>
                                <div class="small text-secondary"><?= e((string) $definition['name']) ?></div>
                            </td>
                            <td>
                                <?php if ($effect === 'allow'): ?>
                                    <span class="badge bg-success">allow</span>
                                <?php elseif ($effect === 'deny'): ?>
                                    <span class="badge bg-danger">deny</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">none</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($direct !== null): ?>
                                    <?= $direct['effect'] === 'allow'
                                        ? '<span class="badge bg-success">allow</span>'
                                        : '<span class="badge bg-danger">deny</span>' ?>
                                    <span class="text-secondary">
                                        <?= e(format_datetime($direct['granted_at'] ?? null)) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-secondary">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <form method="post" action="<?= e(route('admin.users.permissions', ['id' => $userId])) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="permission" value="<?= e((string) $code) ?>">
                                        <input type="hidden" name="action" value="allow">
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Grant">
                                            Grant
                                        </button>
                                    </form>
                                    <form method="post" action="<?= e(route('admin.users.permissions', ['id' => $userId])) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="permission" value="<?= e((string) $code) ?>">
                                        <input type="hidden" name="action" value="deny">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Deny">
                                            Deny
                                        </button>
                                    </form>
                                    <?php if ($direct !== null): ?>
                                        <form method="post" action="<?= e(route('admin.users.permissions', ['id' => $userId])) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="permission" value="<?= e((string) $code) ?>">
                                            <input type="hidden" name="action" value="revoke">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="Revoke">
                                                Revoke
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isOwnerOnly): ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endforeach; ?>
