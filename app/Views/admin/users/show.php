<?php
/**
 * @var array<string,mixed> $user
 * @var array<int,array<string,mixed>> $roles
 * @var array<int,array<string,mixed>> $allRoles
 * @var array<string,array{effect:string,sources:array<int,string>}> $effective
 * @var array<int,array<string,mixed>> $direct
 * @var array<int,array<string,mixed>> $audit
 * @var bool $canDelegate
 * @var bool $canDeleteUsers
 * @var bool $isManagerScoped
 * @var bool $isOwner
 * @var string $temporaryPassword
 */
$userId = (int) $user['id'];
$temporaryPassword = (string) ($temporaryPassword ?? '');
$identity = leadership_identity_label($user);
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <div class="section-title">User accounts</div>
        <h1 class="h4 mb-1">
            <?= e((string) $user['full_name']) ?>
            <?php if ($identity !== ''): ?>
                <span class="badge text-bg-info align-middle"><?= e($identity) ?></span>
            <?php endif; ?>
        </h1>
        <p class="small text-secondary mb-0 text-break"><?= e((string) $user['email']) ?> &middot; <?= status_badge((string) $user['status']) ?></p>
    </div>
    <a href="<?= e(route('admin.users.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to users</a>
</div>

<?php if ($temporaryPassword !== ''): ?>
    <div class="card shadow-sm border-primary mb-4" id="temporary-password-panel">
        <div class="card-body">
            <div class="section-title mb-2">One-time credential</div>
            <h2 class="h6 mb-2">Temporary password</h2>
            <p class="small text-secondary mb-3">Copy it now and give it to the account holder. It is not included in the confirmation notice and will not be shown again.</p>
            <div class="input-group" style="max-width: 34rem;">
                <input type="text" class="form-control font-monospace" id="temporary_password_value"
                       value="<?= e($temporaryPassword) ?>" readonly data-temporary-password>
                <button type="button" class="btn btn-outline-primary"
                        data-copy-temporary-password data-copy-target="temporary_password_value">
                    Copy password
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title mb-3">Profile</div>
                <dl class="row small mb-0">
                    <dt class="col-sm-4">Full name</dt>
                    <dd class="col-sm-8"><?= e((string) $user['full_name']) ?></dd>

                    <dt class="col-sm-4">Identity</dt>
                    <dd class="col-sm-8"><?= $identity !== '' ? e($identity) : '—' ?></dd>

                    <dt class="col-sm-4">E-mail</dt>
                    <dd class="col-sm-8 text-break"><?= e((string) $user['email']) ?></dd>

                    <dt class="col-sm-4">Employee code</dt>
                    <dd class="col-sm-8"><?= e((string) ($user['employee_code'] ?? '—')) ?></dd>

                    <dt class="col-sm-4">Designation</dt>
                    <dd class="col-sm-8"><?= e((string) ($user['designation'] ?? '—')) ?></dd>

                    <dt class="col-sm-4">Phone</dt>
                    <dd class="col-sm-8"><?= e((string) ($user['phone'] ?? '—')) ?></dd>

                    <dt class="col-sm-4">Status</dt>
                    <dd class="col-sm-8"><?= status_badge((string) $user['status']) ?></dd>

                    <dt class="col-sm-4">System owner</dt>
                    <dd class="col-sm-8"><?= (int) $user['is_system_owner'] === 1 ? 'yes' : 'no' ?></dd>

                    <dt class="col-sm-4">Last sign-in</dt>
                    <dd class="col-sm-8"><?= e(format_datetime($user['last_login_at'] ?? null)) ?></dd>

                    <dt class="col-sm-4">Locked until</dt>
                    <dd class="col-sm-8"><?= e(format_datetime($user['locked_until'] ?? null) ?: '—') ?></dd>
                </dl>
            </div>
        </div>

        <?php if (!$isManagerScoped): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title mb-3">Access</div>
                <h2 class="h6 mb-3">Roles</h2>
                <?php if (can('roles.manage')): ?>
                    <form method="post" action="<?= e(route('admin.users.roles', ['id' => $userId])) ?>" novalidate>
                        <?= csrf_field() ?>
                        <div class="row g-2 mb-3">
                            <?php foreach ($allRoles as $role): ?>
                                <?php
                                $assigned = false;
                                foreach ($roles as $assignedRole) {
                                    if ((int) $assignedRole['id'] === (int) $role['id']) {
                                        $assigned = true;
                                        break;
                                    }
                                }
                                ?>
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="role_ids[]"
                                               value="<?= e((string) $role['id']) ?>" id="assigned_role_<?= e((string) $role['id']) ?>"
                                            <?= $assigned ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="assigned_role_<?= e((string) $role['id']) ?>">
                                            <?= e((string) $role['name']) ?>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">Save roles</button>
                    </form>
                <?php else: ?>
                    <div class="row g-2">
                        <?php foreach ($roles as $assignedRole): ?>
                            <div class="col-md-6 small">
                                <span class="badge text-bg-secondary"><?= e((string) $assignedRole['name']) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($roles === []): ?>
                            <div class="col-12 small text-secondary">No roles assigned.</div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <div class="list-toolbar mb-3">
                    <div>
                        <div class="section-title">Access</div>
                        <h2 class="h6 mb-0">Effective permissions</h2>
                    </div>
                    <?php if ($canDelegate): ?>
                        <a href="<?= e(route('admin.users.permissions.view', ['id' => $userId])) ?>" class="btn btn-sm btn-outline-primary">
                            Delegated administration
                        </a>
                    <?php endif; ?>
                </div>
                <?php if ($effective === []): ?>
                    <p class="text-secondary small mb-0">No permissions are active for this account.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                            <tr>
                                <th scope="col">Permission</th>
                                <th scope="col">Effect</th>
                                <th scope="col">Source</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($effective as $code => $entry): ?>
                                <tr>
                                    <td><code><?= e((string) $code) ?></code></td>
                                    <td>
                                        <?= $entry['effect'] === 'allow'
                                            ? '<span class="badge bg-success">allow</span>'
                                            : '<span class="badge bg-danger">deny</span>' ?>
                                    </td>
                                    <td class="small text-secondary"><?= e(implode(', ', $entry['sources'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-xl-5">
        <?php if (can('users.manage')): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <div class="section-title mb-3">Actions</div>
                    <h2 class="h6 mb-3">Manage account</h2>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= e(route('admin.users.edit', ['id' => $userId])) ?>" class="btn btn-sm btn-outline-secondary">Edit details</a>
                        <?php if (!$isManagerScoped): ?>
                            <a href="<?= e(route('admin.users.effective', ['id' => $userId])) ?>" class="btn btn-sm btn-outline-secondary">Permission matrix</a>
                        <?php endif; ?>
                    </div>

                    <hr>

                    <h3 class="h6">Change status</h3>
                    <form method="post" action="<?= e(route('admin.users.status', ['id' => $userId])) ?>" class="mb-3">
                        <?= csrf_field() ?>
                        <div class="row g-2 align-items-end">
                            <div class="col-sm-8">
                                <label class="form-label small" for="account_status">Account status</label>
                                <select class="form-select form-select-sm" id="account_status" name="status">
                                    <option value="active">Active</option>
                                    <option value="suspended">Suspended</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <button type="submit" class="btn btn-sm btn-primary w-100">Apply</button>
                            </div>
                        </div>
                    </form>

                    <?php if (!$isManagerScoped): ?>
                        <h3 class="h6">Password</h3>
                        <form method="post" action="<?= e(route('admin.users.password', ['id' => $userId])) ?>" class="mb-3">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Issue temporary password</button>
                        </form>

                        <form method="post" action="<?= e(route('admin.users.unlock', ['id' => $userId])) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Clear sign-in lockout</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($canDeleteUsers): ?>
                        <hr>
                        <h3 class="h6 text-danger">Delete / archive</h3>
                        <div class="d-flex flex-wrap gap-2">
                            <form method="post" action="<?= e(route('admin.users.archive', ['id' => $userId])) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-warning" data-confirm="Archive this account? It will be deactivated and hidden from active lists, but historical records will remain.">Archive account</button>
                            </form>
                            <form method="post" action="<?= e(route('admin.users.destroy', ['id' => $userId])) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Permanently delete this account? If historical records reference it, deletion will be blocked and you will be shown what must be removed/handled first.">Delete permanently</button>
                            </form>
                            <?php if (can_any(['system.config', 'system.force_delete']) && $userId !== (int) ($auth_user['id'] ?? 0) && (int) ($user['is_system_owner'] ?? 0) !== 1): ?>
                                <form method="post" action="<?= e(route('admin.users.force_destroy', ['id' => $userId])) ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="FORCE DELETE user '<?= e((string) $user['email']) ?>'? This permanently deletes the account AND all history that references it: their inspections and answers, damage reports/history/comments they authored, and report generations/shares they created. This cannot be undone.">Force delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (can('system.owner.manage')): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <div class="section-title mb-3">Governance</div>
                    <h2 class="h6 mb-3">System ownership</h2>
                    <form method="post" action="<?= e(route('admin.users.owner', ['id' => $userId])) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="is_owner" value="<?= (int) $user['is_system_owner'] === 1 ? '0' : '1' ?>">
                        <button type="submit" class="btn btn-sm <?= (int) $user['is_system_owner'] === 1 ? 'btn-outline-danger' : 'btn-outline-warning' ?>">
                            <?= (int) $user['is_system_owner'] === 1 ? 'Remove system ownership' : 'Designate as system owner' ?>
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$isManagerScoped): ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="section-title mb-3">History</div>
                <h2 class="h6 mb-3">Audit history</h2>
                <?php if ($audit === []): ?>
                    <p class="small text-secondary mb-0">No audit entries exist for this account yet.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($audit as $entry): ?>
                            <li class="list-group-item px-0 py-2">
                                <div class="small">
                                    <code><?= e((string) $entry['action']) ?></code>
                                    <span class="text-secondary">&middot; <?= e(format_datetime($entry['created_at'] ?? null)) ?></span>
                                </div>
                                <div class="small text-secondary"><?= e((string) ($entry['summary'] ?? '')) ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
