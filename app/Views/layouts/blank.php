<?php
/**
 * @var string $content
 * @var array<string,mixed> $auth_user
 * @var array<string,string|null> $flash
 */

$university = \App\Services\SettingService::universityName();
$systemName = \App\Services\SettingService::systemName();
$shortName = \App\Services\SettingService::shortName();
$showFooter = \App\Services\SettingService::bool('general.show_footer', true);
$showUniversity = \App\Services\SettingService::bool('general.show_university_name', true);
$showSystem = \App\Services\SettingService::bool('general.show_system_name', true);
$footerText = trim((string) setting('general.footer_text', ''));
$supportEmail = trim((string) setting('general.support_email', ''));
$footerParts = [];

if ($footerText !== '') {
    $footerParts[] = $footerText;
} else {
    if ($showUniversity && $university !== '') {
        $footerParts[] = $university;
    }
    if ($showSystem && $systemName !== '') {
        $footerParts[] = $systemName;
    }
}

if ($supportEmail !== '') {
    $footerParts[] = $supportEmail;
}

$footer = implode(' · ', $footerParts);
$background = (string) setting('general.login_background', '');
$backgroundUrl = $background !== '' ? route('media.background', ['file' => $background]) : null;
$bodyStyle = branding_css_vars();

if ($backgroundUrl !== null) {
    $bodyStyle .= " --auth-bg-image: url('" . $backgroundUrl . "');";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title ?? 'Sign in') ?> &middot; <?= e($shortName) ?></title>
    <link rel="icon" type="image/x-icon" href="<?= e(asset('assets/img/favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="auth-body<?php echo $backgroundUrl !== null ? ' has-background' : '' ?>"
      style="<?= e($bodyStyle) ?>">
<div class="auth-flash position-fixed top-0 start-0 w-100 p-3" style="z-index:10;">
    <div class="container" style="max-width:1080px;">
        <?php if (!empty($flash['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= e($flash['success']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flash['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= e($flash['error']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flash['info'])): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <?= e($flash['info']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
    </div>
</div>
<?= $content ?>
<?php if ($showFooter && $footer !== ''): ?>
    <p class="position-fixed bottom-0 start-0 w-100 text-center small py-2 mb-0" style="z-index:10; color:#6b8eb0;">
        <?= e($footer) ?>
    </p>
<?php endif; ?>
<script src="<?= e(asset('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
