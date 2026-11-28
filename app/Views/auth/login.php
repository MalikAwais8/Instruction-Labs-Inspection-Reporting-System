<?php
/**
 * @var string $redirect
 * @var string $email
 */

$old = old_input();
$email = (string) ($old['email'] ?? $email);
$redirect = (string) ($old['redirect'] ?? $redirect);
$university = \App\Services\SettingService::universityName();
$tagline = (string) setting('general.login_tagline', 'Instructional Lab Inspection');
$heading = (string) setting('general.login_heading', 'LabInspector');
$message = (string) setting('general.login_message', 'Secure access for authorized inspectors, lab managers, and faculty. Review, audit, and certify instructional labs across campus.');
$showLogo = \App\Services\SettingService::bool('general.show_logo', true);
$showUniversity = \App\Services\SettingService::bool('general.show_university_name', true);
$showTagline = \App\Services\SettingService::bool('general.show_tagline', true);
$showBrandMessage = \App\Services\SettingService::bool('general.show_brand_message', true);
$logo = (string) setting('general.brand_logo', '');
$logoUrl = $showLogo && $logo !== '' ? route('media.logo', ['file' => $logo]) : null;
?>
<div class="login-container">
    <!-- left: university identity -->
    <div class="brand-panel">
        <div>
            <?php if ($showLogo || $showUniversity || $showTagline): ?>
                <div class="university-logo">
                    <?php if ($showLogo): ?>
                        <div class="logo-icon<?= $logoUrl !== null ? ' has-image' : '' ?>">
                            <?php if ($logoUrl !== null): ?>
                                <img src="<?= e($logoUrl) ?>" alt="">
                            <?php else: ?>
                                <?= icon('microscope') ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($showUniversity || $showTagline): ?>
                        <div class="logo-text">
                            <?php if ($showUniversity): ?>
                                <?= e($university) ?>
                            <?php endif; ?>
                            <?php if ($showTagline): ?>
                                <span><?= e($tagline) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($showBrandMessage): ?>
                <div class="brand-message">
                    <h2><?= icon('clipboard') ?> <?= e($heading) ?></h2>
                    <p><?= e($message) ?></p>
                </div>
            <?php endif; ?>
        </div>
        <div class="inspection-badge">
            <?= icon('shield') ?>
            <div>
                Inspection Portal
                <small>Role-based access &mdash; Encrypted session</small>
            </div>
        </div>
    </div>

    <!-- right: sign-in form -->
    <div class="form-panel">
        <div class="form-header">
            <h1>Welcome back</h1>
            <p>
                <?= icon('lock') ?> Sign in to your inspection account
                <span class="role-tag"><?= icon('user-grad') ?> LAB STAFF</span>
            </p>
        </div>

        <form method="post" action="<?= e(route('auth.login')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="redirect" value="<?= e($redirect) ?>">

            <div class="mb-4">
                <label for="email" class="form-label">University e-mail</label>
                <div class="input-field">
                    <?= icon('people') ?>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= e($email) ?>" placeholder="name@university.edu.pk"
                           required autofocus autocomplete="username">
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">Password</label>
                <div class="input-field">
                    <?= icon('key') ?>
                    <input type="password" class="form-control" id="password" name="password"
                           placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;"
                           required autocomplete="current-password">
                    <button type="button" class="toggle-pw" data-toggle-password="password" aria-label="Show password" aria-pressed="false" title="Show password">
                        <?= icon('eye') ?>
                    </button>
                </div>
            </div>

            <button type="submit" class="login-btn">
                <?= icon('arrow-right') ?> Access Inspection Dashboard
            </button>
        </form>

        <div class="security-note">
            <?= icon('shield') ?>
            <span>This system is monitored for lab inspection integrity. Unauthorized access is prohibited.</span>
            <span class="lab-tag"><?= icon('flask') ?> LAB-INS</span>
        </div>
    </div>
</div>
