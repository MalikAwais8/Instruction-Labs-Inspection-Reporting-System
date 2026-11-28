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

                    <?= \App\Support\View::partial('components.password-field', [
                        'id'          => 'current_password',
                        'name'        => 'current_password',
                        'label'       => 'Current password',
                        'autocomplete' => 'current-password',
                    ]) ?>

                    <?= \App\Support\View::partial('components.password-field', [
                        'id'          => 'password',
                        'name'        => 'password',
                        'label'       => 'New password',
                        'minLength'   => $min,
                    ]) ?>

                    <?= \App\Support\View::partial('components.password-field', [
                        'id'          => 'password_confirmation',
                        'name'        => 'password_confirmation',
                        'label'       => 'Confirm new password',
                        'minLength'   => $min,
                    ]) ?>

                    <button type="submit" class="btn btn-primary">Update password</button>
                    <a href="<?= e(route('profile.show')) ?>" class="btn btn-outline-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>
