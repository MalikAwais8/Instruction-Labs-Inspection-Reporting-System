<?php
/**
 * @var array<string,array<string,mixed>> $registry
 * @var array<string,array<int,string>> $groups
 * @var array<string,array<int,array<string,mixed>>> $holders
 * @var array<int,array<string,mixed>> $users
 * @var bool $isOwner
 */
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <div class="section-title">Access control</div>
        <h1 class="h4 mb-1">Permission registry</h1>
        <p class="small text-secondary mb-0">Registry entries are the capabilities that can be attached to roles or delegated to an account.</p>
    </div>
    <span class="badge text-bg-secondary"><?= e((string) count($registry)) ?> permission(s)</span>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <?php foreach ($groups as $group => $codes): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <div class="list-toolbar mb-3">
                        <div>
                            <div class="section-title">Registry</div>
                            <h2 class="h6 mb-0"><?= e(ucfirst(str_replace('_', ' ', (string) $group))) ?></h2>
                        </div>
                        <span class="badge text-bg-secondary"><?= e((string) count($codes)) ?></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                            <tr>
                                <th scope="col">Permission</th>
                                <th scope="col">Description</th>
                                <th scope="col">Flags</th>
                                <th scope="col">Holders</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($codes as $code): ?>
                                <?php
                                $definition = $registry[(string) $code];
                                $codeHolders = $holders[(string) $code] ?? [];
                                ?>
                                <tr>
                                    <td>
                                        <code><?= e((string) $code) ?></code>
                                        <div class="small text-secondary"><?= e((string) $definition['name']) ?></div>
                                    </td>
                                    <td class="small"><?= e((string) ($definition['description'] ?? '')) ?></td>
                                    <td class="small">
                                        <?php if (!empty($definition['owner_only'])): ?>
                                            <span class="badge bg-warning text-dark">owner only</span>
                                        <?php endif; ?>
                                        <?php if (empty($definition['delegable'])): ?>
                                            <span class="badge bg-secondary">not delegable</span>
                                        <?php endif; ?>
                                        <?php if (!empty($definition['system'])): ?>
                                            <span class="badge text-bg-light border">system</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?php if ($codeHolders === []): ?>
                                            <span class="text-secondary">—</span>
                                        <?php else: ?>
                                            <?php foreach ($codeHolders as $holder): ?>
                                                <?php $identity = leadership_identity_label($holder); ?>
                                                <?php if (can('users.view')): ?>
                                                    <a href="<?= e(route('admin.users.show', ['id' => $holder['id']])) ?>" class="badge text-bg-light border text-decoration-none mb-1">
                                                        <?= e((string) $holder['full_name']) ?>
                                                        <?php if ($identity !== ''): ?>(<?= e($identity) ?>)<?php endif; ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="badge text-bg-light border mb-1">
                                                        <?= e((string) $holder['full_name']) ?>
                                                        <?php if ($identity !== ''): ?>(<?= e($identity) ?>)<?php endif; ?>
                                                    </span>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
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

    <div class="col-xl-4">
        <?php if (can('permissions.delegate')): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <div class="section-title mb-2">Delegation</div>
                    <h2 class="h6 mb-3">Bulk grant permissions</h2>

                    <form method="post" action="<?= e(route('admin.permissions.grant')) ?>" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="user_id" class="form-label">Account</label>
                            <select class="form-select" id="user_id" name="user_id" required>
                                <?php foreach ($users as $account): ?>
                                    <option value="<?= e((string) $account['id']) ?>">
                                        <?= e((string) $account['full_name']) ?> (<?= e((string) $account['email']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="permissions_grant" class="form-label">Permissions <span class="small text-secondary">(select one or more)</span></label>
                            <select class="form-select" id="permissions_grant" name="permissions[]" multiple size="10" required>
                                <?php foreach ($registry as $code => $definition): ?>
                                    <option value="<?= e((string) $code) ?>"><?= e((string) $code) ?> — <?= e((string) ($definition['name'] ?? '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="note" class="form-label">Note (optional)</label>
                            <input type="text" class="form-control" id="note" name="note" maxlength="255">
                        </div>

                        <button type="submit" class="btn btn-primary">Grant selected permissions</button>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="section-title mb-2">Delegation</div>
                    <h2 class="h6 mb-3">Bulk revoke permissions</h2>
                    <form method="post" action="<?= e(route('admin.permissions.revoke')) ?>" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="revoke_user" class="form-label">Account</label>
                            <select class="form-select" id="revoke_user" name="user_id" required>
                                <?php foreach ($users as $account): ?>
                                    <option value="<?= e((string) $account['id']) ?>">
                                        <?= e((string) $account['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="permissions_revoke" class="form-label">Permissions <span class="small text-secondary">(select one or more)</span></label>
                            <select class="form-select" id="permissions_revoke" name="permissions[]" multiple size="10" required>
                                <?php foreach ($registry as $code => $definition): ?>
                                    <option value="<?= e((string) $code) ?>"><?= e((string) $code) ?> — <?= e((string) ($definition['name'] ?? '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-outline-danger">Revoke selected permissions</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
