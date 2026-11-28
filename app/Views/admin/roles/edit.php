<?php
/**
 * @var array<string,mixed> $role
 * @var array<string,array<string,mixed>> $rows
 * @var array<string,array<string,mixed>> $registry
 * @var array<int,array<string,mixed>> $holders
 * @var bool $isOwner
 */
$roleId = (int) $role['id'];

$groups = [];
foreach ($registry as $code => $definition) {
    $groups[(string) $definition['group']][$code] = $definition;
}

$attached = count(array_filter($rows, static fn (array $row): bool => ($row['effect'] ?? '') === 'allow'));
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <div class="section-title">Access control</div>
        <h1 class="h4 mb-1"><?= e((string) $role['name']) ?></h1>
        <p class="small text-secondary mb-0">
            <code><?= e((string) $role['code']) ?></code>
            &middot; <?= e((string) count($holders)) ?> member(s)
            &middot; <?= e((string) $attached) ?> permission(s)
        </p>
    </div>
    <a href="<?= e(route('admin.roles.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to roles</a>
</div>

<div class="row g-4">
    <div class="col-xl-4">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title mb-3">Role details</div>
                <form method="post" action="<?= e(route('admin.roles.update', ['id' => $roleId])) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" class="form-control" id="name" name="name"
                               value="<?= e((string) $role['name']) ?>" required maxlength="120">
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?= e((string) ($role['description'] ?? '')) ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="hierarchy_level" class="form-label">Hierarchy level</label>
                        <input type="number" class="form-control" id="hierarchy_level" name="hierarchy_level"
                               value="<?= e((string) $role['hierarchy_level']) ?>" min="0" max="100">
                    </div>
                    <button type="submit" class="btn btn-primary">Save role</button>
                </form>
                <?php if (can('roles.manage') && (int) ($role['is_system'] ?? 0) !== 1): ?>
                    <hr>
                    <form method="post" action="<?= e(route('admin.roles.destroy', ['id' => $roleId])) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this role? If users are assigned, deletion will be blocked and you will be told what to remove first.">Delete role</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <div class="list-toolbar mb-3">
                    <div>
                        <div class="section-title">Membership</div>
                        <h2 class="h6 mb-0">Accounts with this role</h2>
                    </div>
                    <span class="badge text-bg-secondary"><?= e((string) count($holders)) ?></span>
                </div>
                <?php if ($holders === []): ?>
                    <p class="small text-secondary mb-0">No account holds this role.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($holders as $holder): ?>
                            <?php $identity = leadership_identity_label($holder); ?>
                            <li class="list-group-item px-0 py-2">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <?php if (can('users.view')): ?>
                                            <a class="text-decoration-none"
                                               href="<?= e(route('admin.users.show', ['id' => $holder['id']])) ?>"><?= e((string) $holder['full_name']) ?></a>
                                        <?php else: ?>
                                            <span><?= e((string) $holder['full_name']) ?></span>
                                        <?php endif; ?>
                                        <?php if ($identity !== ''): ?>
                                            <span class="badge text-bg-info ms-1"><?= e($identity) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?= status_badge((string) $holder['status']) ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-8">
        <?php foreach ($groups as $group => $definitions): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <div class="list-toolbar mb-3">
                        <div>
                            <div class="section-title">Permissions</div>
                            <h2 class="h6 mb-0"><?= e(ucfirst(str_replace('_', ' ', (string) $group))) ?></h2>
                        </div>
                        <span class="badge text-bg-secondary"><?= e((string) count($definitions)) ?></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-fixed align-middle mb-0 w-100" style="min-width:560px">
                            <colgroup>
                                <col style="width:58%">
                                <col style="width:20%">
                                <col style="width:22%">
                            </colgroup>
                            <thead>
                            <tr>
                                <th scope="col">Permission</th>
                                <th scope="col">State</th>
                                <th scope="col" class="text-end">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($definitions as $code => $definition): ?>
                                <?php $row = $rows[(string) $code] ?? null; ?>
                                <tr>
                                    <td>
                                        <code><?= e((string) $code) ?></code>
                                        <div class="small text-secondary"><?= e((string) $definition['name']) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($row === null): ?>
                                            <span class="badge bg-secondary">not attached</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">attached</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if (can('roles.manage')): ?>
                                            <form method="post" action="<?= e(route('admin.roles.permissions', ['id' => $roleId])) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="permission" value="<?= e((string) $code) ?>">
                                                <input type="hidden" name="action" value="<?= $row === null ? 'allow' : 'revoke' ?>">
                                                <button type="submit" class="btn btn-sm <?= $row === null ? 'btn-outline-primary' : 'btn-outline-danger' ?>">
                                                    <?= $row === null ? 'Attach' : 'Remove' ?>
                                                </button>
                                            </form>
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
    </div>
</div>
