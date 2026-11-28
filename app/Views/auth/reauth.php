<?php
/**
 * @var string $redirect
 * @var string $pendingToken
 */

$showLogo = \App\Services\SettingService::bool('general.show_logo', true);
$logo = (string) setting('general.brand_logo', '');
$logoUrl = $showLogo && $logo !== '' ? route('media.logo', ['file' => $logo]) : null;
?>
<div class="auth-center-card text-start">
    <div class="d-flex align-items-center gap-3 mb-3">
        <?php if ($showLogo): ?>
            <div class="logo-icon<?= $logoUrl !== null ? ' has-image' : '' ?>">
                <?php if ($logoUrl !== null): ?>
                    <img src="<?= e($logoUrl) ?>" alt="">
                <?php else: ?>
                    <?= icon('shield') ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div>
            <h1 class="h5 mb-0" style="color:#fff;">Confirm your identity</h1>
            <p class="small mb-0" style="color:#8aa9c9;">
                <?= $pendingToken !== '' ? 'Your changes will be saved automatically.' : 'This action is sensitive.' ?>
            </p>
        </div>
    </div>

    <form method="post" action="<?= e(route('auth.reauth')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
        <input type="hidden" name="pending_token" value="<?= e($pendingToken) ?>">

        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <div class="input-field">
                <?= icon('key') ?>
                <input type="password" class="form-control" id="password" name="password"
                       required autofocus autocomplete="current-password">
                <button type="button" class="toggle-pw" data-toggle-password="password" aria-label="Show password" aria-pressed="false" title="Show password">
                    <?= icon('eye') ?>
                </button>
            </div>
        </div>

        <button type="submit" class="login-btn mt-2"><?= icon('arrow-right') ?> Continue</button>
        <a href="<?= e(route('dashboard.index')) ?>" class="btn btn-link w-100 mt-2">Cancel</a>
    </form>
</div>
