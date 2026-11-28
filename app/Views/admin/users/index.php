<?php
/**
 * @var array<int,array<string,mixed>> $users
 * @var array<string,mixed> $paginator
 * @var array<string,mixed> $filters
 * @var array<int,array<string,mixed>> $roles
 * @var string $queryString
 */
?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(route('admin.users.index')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label small">Search</label>
                <input type="search" class="form-control form-control-sm" id="search" name="search"
                       value="<?= e((string) ($filters['search'] ?? '')) ?>" placeholder="Name, e-mail or employee code">
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small">Status</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="">All</option>
                    <?php foreach (['active', 'suspended', 'inactive'] as $status): ?>
                        <option value="<?= e($status) ?>" <?= ($filters['status'] ?? '') === $status ? 'selected' : '' ?>>
                            <?= e(ucfirst($status)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="role_id" class="form-label small">Role</label>
                <select class="form-select form-select-sm" id="role_id" name="role_id">
                    <option value="">All</option>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= e((string) $role['id']) ?>" <?= (int) ($filters['role_id'] ?? 0) === (int) $role['id'] ? 'selected' : '' ?>>
                            <?= e((string) $role['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="<?= e(route('admin.users.index')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
    <p class="small text-secondary mb-0">
        Showing <?= e((string) $paginator->from()) ?>&ndash;<?= e((string) $paginator->to()) ?>
        of <?= e((string) $paginator->total()) ?> accounts
    </p>
    <?php if (can('users.manage')): ?>
        <a href="<?= e(route('admin.users.create')) ?>" class="btn btn-sm btn-primary">Create account</a>
    <?php endif; ?>
</div>

<?php if ($users === []): ?>
    <div class="card shadow-sm"><div class="card-body"><p class="text-secondary small mb-0">No accounts match the current filters.</p></div></div>
<?php else: ?>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">E-mail</th>
                    <th scope="col">Roles</th>
                    <th scope="col">Status</th>
                    <th scope="col">Last sign-in</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $row): ?>
                    <?php
                    $roleCodes = array_filter(explode(',', (string) ($row['role_codes'] ?? '')));
                    ?>
                    <tr>
                        <td>
                            <a href="<?= e(route('admin.users.show', ['id' => $row['id']])) ?>"><?= e((string) $row['full_name']) ?></a>
                            <?php if ((int) $row['is_system_owner'] === 1): ?>
                                <span class="badge text-bg-warning ms-1">owner</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-break"><?= e((string) $row['email']) ?></td>
                        <td class="small">
                            <?php if ($roleCodes === []): ?>
                                <span class="text-secondary">—</span>
                            <?php else: ?>
                                <?php foreach ($roleCodes as $code): ?>
                                    <span class="badge text-bg-light border"><?= e((string) $code) ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td><?= status_badge((string) $row['status']) ?></td>
                        <td class="small text-secondary text-nowrap"><?= e(format_datetime($row['last_login_at'] ?? null)) ?></td>
                        <td class="text-end">
                            <a href="<?= e(route('admin.users.show', ['id' => $row['id']])) ?>" class="btn btn-sm btn-outline-secondary">View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?= pagination($paginator, $queryString !== '' ? '?' . $queryString : '', 'User list pages') ?>
<?php endif; ?>
