<?php
/**
 * @var array<string,mixed> $user
 */
$min = (int) config('security.password_min_length', 8);
?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 text-uppercase text-secondary">Change your password</h2>

                <form method="post" action="<?= e(route('profile.password')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password"
                               required autocomplete="current-password">
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">New password</label>
                        <input type="password" class="form-control" id="password" name="password"
                               required minlength="<?= e((string) $min) ?>" autocomplete="new-password">
                    </div>

                    <div class="mb-3">
                        <label for="password_confirmation" class="form-label">Confirm new password</label>
                        <input type="password" class="form-control" id="password_confirmation" name="password_confirmation"
                               required minlength="<?= e((string) $min) ?>" autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary">Update password</button>
                    <a href="<?= e(route('profile.show')) ?>" class="btn btn-outline-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>
