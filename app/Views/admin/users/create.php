<?php
/**
 * @var array<int,array<string,mixed>> $roles
 * @var array<int,string> $allowedDomains
 * @var array<string,mixed> $passwordPolicy
 */
$old = old_input();
?>
<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-secondary">New account</h2>

                <form method="post" action="<?= e(route('admin.users.store')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="full_name" class="form-label">Full name</label>
                            <input type="text" class="form-control" id="full_name" name="full_name"
                                   value="<?= e((string) ($old['full_name'] ?? '')) ?>" required maxlength="150">
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label">E-mail address</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?= e((string) ($old['email'] ?? '')) ?>" required maxlength="190">
                        </div>
                        <div class="col-md-6">
                            <label for="employee_code" class="form-label">Employee code</label>
                            <input type="text" class="form-control" id="employee_code" name="employee_code"
                                   value="<?= e((string) ($old['employee_code'] ?? '')) ?>" maxlength="60">
                        </div>
                        <div class="col-md-6">
                            <label for="designation" class="form-label">Designation</label>
                            <input type="text" class="form-control" id="designation" name="designation"
                                   value="<?= e((string) ($old['designation'] ?? '')) ?>" maxlength="120">
                        </div>
                        <div class="col-md-6">
                            <label for="phone" class="form-label">Phone number</label>
                            <input type="text" class="form-control" id="phone" name="phone" inputmode="numeric" pattern="[0-9]*"
                                   value="<?= e((string) ($old['phone'] ?? '')) ?>" maxlength="<?= e((string) phone_max_digits()) ?>">
                            <div class="form-text">Digits only, at most <?= e((string) phone_max_digits()) ?> digits.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="status" class="form-label">Status</label>
                            <?php $oldStatus = (string) ($old['status'] ?? 'active'); ?>
                            <select class="form-select" id="status" name="status">
                                <option value="active" <?= $oldStatus === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $oldStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                <option value="suspended" <?= $oldStatus === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <?= \App\Support\View::partial('components.password-field', [
                                'id'        => 'password',
                                'name'      => 'password',
                                'label'     => 'Password',
                                'required'  => false,
                                'minLength' => (int) ($passwordPolicy['min'] ?? 12),
                                'help'      => 'Leave blank to issue a temporary password.',
                            ]) ?>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Roles</label>
                            <div class="row g-2">
                                <?php $oldRoleIds = array_map('intval', (array) ($old['role_ids'] ?? [])); ?>
                                <?php foreach ($roles as $role): ?>
                                    <div class="col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="role_ids[]"
                                                   value="<?= e((string) $role['id']) ?>"
                                                   id="role_<?= e((string) $role['id']) ?>"
                                                   <?= in_array((int) $role['id'], $oldRoleIds, true) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="role_<?= e((string) $role['id']) ?>">
                                                <?= e((string) $role['name']) ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mt-4 pt-3 border-top">
                        <button type="submit" class="btn btn-primary">Create account</button>
                        <a href="<?= e(route('admin.users.index')) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
