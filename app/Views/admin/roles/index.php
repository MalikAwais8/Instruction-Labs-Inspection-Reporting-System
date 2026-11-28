<?php
/**
 * @var array<int,array<string,mixed>> $roles
 * @var array<int,array<int,string>> $summary
 * @var array<string,array<string,mixed>> $registry
 * @var \App\Support\Paginator $paginator
 */
?>
<div class="row g-4">
    <div class="col-xl-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="list-toolbar mb-3">
                    <div>
                        <div class="section-title">Access control</div>
                        <h2 class="h5 mb-1">Roles</h2>
                        <p class="small text-secondary mb-0">Review role membership and the capabilities attached to each role.</p>
                    </div>
                    <span class="badge text-bg-secondary"><?= e((string) $paginator->total()) ?> role(s)</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th scope="col">Role</th>
                            <th scope="col">Code</th>
                            <th scope="col">Members</th>
                            <th scope="col">Permissions</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($roles as $role): ?>
                            <?php $codes = $summary[(int) $role['id']] ?? []; ?>
                            <tr>
                                <td>
                                    <a class="fw-semibold text-decoration-none"
                                       href="<?= e(route('admin.roles.edit', ['id' => $role['id']])) ?>"><?= e((string) $role['name']) ?></a>
                                    <?php if ((int) $role['is_system'] === 1): ?>
                                        <span class="badge text-bg-light border ms-1">system</span>
                                    <?php endif; ?>
                                    <?php if (!empty($role['description'])): ?>
                                        <div class="small text-secondary"><?= e((string) $role['description']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= e((string) $role['code']) ?></code></td>
                                <td><?= e((string) $role['user_count']) ?></td>
                                <td class="small"><?= e((string) count($codes)) ?></td>
                                <td class="text-end">
                                    <a href="<?= e(route('admin.roles.edit', ['id' => $role['id']])) ?>" class="btn btn-sm btn-outline-secondary">Manage</a>
                                    <?php if (can('roles.manage') && (int) ($role['is_system'] ?? 0) !== 1): ?>
                                        <form method="post" action="<?= e(route('admin.roles.destroy', ['id' => $role['id']])) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this role? If users are assigned, deletion will be blocked and you will be told what to remove first.">Delete</button>
                                        </form>
                                        <?php if (can_any(['system.config', 'system.force_delete'])): ?>
                                            <form method="post" action="<?= e(route('admin.roles.force_destroy', ['id' => $role['id']])) ?>" class="d-inline">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-sm btn-danger" data-confirm="FORCE DELETE role '<?= e((string) $role['code']) ?>'? This permanently deletes the role and detaches it from all <?= e((string) $role['user_count']) ?> assigned user(s). Those users lose the permissions granted by this role. This cannot be undone.">Force delete</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?= pagination($paginator, '', 'Role pages') ?>
    </div>

    <div class="col-xl-4">
        <?php if (can('roles.manage')): ?>
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="section-title mb-2">New role</div>
                    <h2 class="h6 mb-3">Create a role</h2>
                    <form method="post" action="<?= e(route('admin.roles.store')) ?>" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="code" class="form-label">Code</label>
                            <input type="text" class="form-control" id="code" name="code"
                                   pattern="[a-z0-9]+(?:-[a-z0-9]+)*" required maxlength="60" placeholder="lab-manager">
                        </div>

                        <div class="mb-3">
                            <label for="name" class="form-label">Name</label>
                            <input type="text" class="form-control" id="name" name="name" required maxlength="120">
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="2"></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="hierarchy_level" class="form-label">Hierarchy level</label>
                            <input type="number" class="form-control" id="hierarchy_level" name="hierarchy_level"
                                   value="10" min="0" max="100">
                        </div>

                        <button type="submit" class="btn btn-primary">Create role</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
