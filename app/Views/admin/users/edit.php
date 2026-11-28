<?php
/**
 * @var array<string,mixed> $user
 * @var array<int,array<string,mixed>> $roles
 * @var array<int,string> $allowedDomains
 */
?>
<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-secondary">Edit account</h2>

                <form method="post" action="<?= e(route('admin.users.update', ['id' => (int) $user['id']])) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="full_name" class="form-label">Full name</label>
                            <input type="text" class="form-control" id="full_name" name="full_name"
                                   value="<?= e((string) $user['full_name']) ?>" required maxlength="150">
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label">E-mail address</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?= e((string) $user['email']) ?>" required maxlength="190">
                        </div>
                        <div class="col-md-4">
                            <label for="employee_code" class="form-label">Employee code</label>
                            <input type="text" class="form-control" id="employee_code" name="employee_code"
                                   value="<?= e((string) ($user['employee_code'] ?? '')) ?>" maxlength="60">
                        </div>
                        <div class="col-md-4">
                            <label for="designation" class="form-label">Designation</label>
                            <input type="text" class="form-control" id="designation" name="designation"
                                   value="<?= e((string) ($user['designation'] ?? '')) ?>" maxlength="120">
                        </div>
                        <div class="col-md-4">
                            <label for="phone" class="form-label">Phone number</label>
                            <input type="text" class="form-control" id="phone" name="phone" inputmode="numeric" pattern="[0-9]*"
                                   value="<?= e((string) ($user['phone'] ?? '')) ?>" maxlength="<?= e((string) phone_max_digits()) ?>">
                            <div class="form-text">Digits only, at most <?= e((string) phone_max_digits()) ?> digits.</div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mt-4 pt-3 border-top">
                        <button type="submit" class="btn btn-primary">Save changes</button>
                        <a href="<?= e(route('admin.users.show', ['id' => (int) $user['id']])) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
