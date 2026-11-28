<?php
/**
 * @var string $content
 * @var array<string,mixed> $auth_user
 * @var array<string,string|null> $flash
 * @var string $current_route
 */

use App\Services\PermissionService;
use App\Services\SettingService;

$current_route = $current_route ?? '';
$user = $auth_user ?? null;
$university = SettingService::universityName();
$systemName = SettingService::systemName();
$shortName = SettingService::shortName();
$showLogo = SettingService::bool('general.show_logo', true);
$showUniversity = SettingService::bool('general.show_university_name', true);
$showSystem = SettingService::bool('general.show_system_name', true);
$showFooter = SettingService::bool('general.show_footer', true);
$appVersion = SettingService::appVersion();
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
$logo = (string) setting('general.brand_logo', '');
$logoUrl = $showLogo && $logo !== '' ? route('media.logo', ['file' => $logo]) : null;
$can = static function (string $permission) use ($user): bool {
    return PermissionService::has($user, $permission);
};
$canAny = static function (array $permissions) use ($user): bool {
    return PermissionService::canAny($user, $permissions);
};
$isSystemAdmin = $user !== null && (PermissionService::isOwner($user) || $can('system.config'));
$leadershipViewer = is_leadership_viewer($user);
$userGuidesAllowed = SettingService::bool('guides.allow_user_guides', false)
    && $can('guides.view_user_guides');
$guidelinesAllowed = SettingService::bool('guides.allow_guidelines', false)
    && $can('guides.view_guidelines');
$structure = !$leadershipViewer && $canAny(['blocks.view', 'labs.view', 'assignments.view']);
$structureActive = strncmp((string) $current_route, 'admin.blocks', 11) === 0
    || strncmp((string) $current_route, 'admin.labs', 10) === 0
    || strncmp((string) $current_route, 'admin.assignments', 17) === 0;
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title ?? $university) ?> &middot; <?= e($shortName) ?></title>
    <link rel="icon" type="image/x-icon" href="<?= e(asset('assets/img/favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="app-shell" style="<?= e(branding_css_vars()) ?>">
    <div class="app-layout">
        <aside class="app-sidebar" id="app-sidebar">
            <div class="sidebar-header">
                <a class="sidebar-brand" href="<?= e(route('dashboard.index')) ?>">
                    <?php if ($showLogo): ?>
                        <span class="brand-icon<?= $logoUrl !== null ? ' has-image' : '' ?>">
                            <?php if ($logoUrl !== null): ?>
                                <img src="<?= e($logoUrl) ?>" alt="">
                            <?php else: ?>
                                <?= icon('microscope') ?>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($showUniversity || $showSystem): ?>
                        <div class="brand-text">
                            <?php if ($showUniversity): ?>
                                <div class="brand-name"><?= e($university) ?></div>
                            <?php endif; ?>
                            <?php if ($showSystem): ?>
                                <div class="brand-sub"><?= e($systemName) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </a>
                <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close navigation">
                    <?= icon('x') ?>
                </button>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-section">
                    <div class="nav-section-title">Main</div>
                    <a class="nav-item <?= $current_route === 'dashboard.index' ? 'active' : '' ?>" href="<?= e(route('dashboard.index')) ?>">
                        <?= icon('chart') ?> <span>Dashboard</span>
                    </a>
                    <?php if (!$leadershipViewer && ($isSystemAdmin || $guidelinesAllowed)): ?>
                        <a class="nav-item <?= $current_route === 'guidelines.index' ? 'active' : '' ?>" href="<?= e(route('guidelines.index')) ?>">
                            <?= icon('journal') ?> <span>Guidelines</span>
                        </a>
                    <?php endif; ?>
                </div>
                <?php if ($structure): ?>
                    <div class="nav-section">
                        <div class="nav-section-title">Structure</div>
                        <?php if ($can('blocks.view')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.blocks', 11) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.blocks.index')) ?>">
                                <?= icon('building') ?> <span>Blocks</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($can('labs.view')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.labs', 10) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.labs.index')) ?>">
                                <?= icon('desktop') ?> <span>Labs</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($can('assignments.view')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.assignments', 17) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.assignments.index')) ?>">
                                <?= icon('people') ?> <span>Assignments</span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="nav-section">
                    <?php if ($leadershipViewer): ?>
                        <div class="nav-section-title">Leadership</div>
                    <?php else: ?>
                        <div class="nav-section-title">Inspections</div>
                    <?php endif; ?>
                    <?php if (!$leadershipViewer): ?>
                        <a class="nav-item <?= strncmp((string) $current_route, 'inspections', 11) === 0 ? 'active' : '' ?>" href="<?= e(route('inspections.index')) ?>">
                            <?= icon('check-square') ?> <span>My Inspections</span>
                        </a>
                        <?php if (($isSystemAdmin || $userGuidesAllowed) && $can('inspections.submit')): ?>
                            <a class="nav-item <?= $current_route === 'guides.executive' ? 'active' : '' ?>" href="<?= e(route('guides.executive')) ?>">
                                <?= icon('journal') ?> <span>Executive Guide</span>
                            </a>
                        <?php endif; ?>
                        <a class="nav-item <?= strncmp((string) $current_route, 'damage', 6) === 0 ? 'active' : '' ?>" href="<?= e(route('damage.index')) ?>">
                            <?= icon('alert-tri') ?> <span>Damage Reports</span>
                        </a>
                    <?php endif; ?>
                    <?php if ($can('reports.view')): ?>
                        <a class="nav-item <?= strncmp((string) $current_route, 'reports', 7) === 0 ? 'active' : '' ?>" href="<?= e(route('reports.index')) ?>">
                            <?= icon('chart') ?> <span>Reports</span>
                        </a>
                    <?php endif; ?>
                    <?php if (!$leadershipViewer && ($isSystemAdmin || $userGuidesAllowed) && $canAny(['reports.view', 'inspections.view_all'])): ?>
                        <a class="nav-item <?= $current_route === 'guides.authority' ? 'active' : '' ?>" href="<?= e(route('guides.authority')) ?>">
                            <?= icon('journal') ?> <span>Authority Guide</span>
                        </a>
                    <?php endif; ?>
                    <?php if (!$leadershipViewer && $can('checklists.view')): ?>
                        <a class="nav-item <?= strncmp((string) $current_route, 'admin.checklists', 15) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.checklists.index')) ?>">
                            <?= icon('journal') ?> <span>Checklists</span>
                        </a>
                    <?php endif; ?>
                    <?php if (!$leadershipViewer && $can('schedules.view')): ?>
                        <a class="nav-item <?= strncmp((string) $current_route, 'admin.schedules', 15) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.schedules.index')) ?>">
                            <?= icon('calendar') ?> <span>Schedules</span>
                        </a>
                    <?php endif; ?>
                </div>
                <?php if (!$leadershipViewer && $canAny(['users.view', 'roles.view', 'system.config', 'audit.view', 'inspections.view_all', 'inspection_periods.view', 'schedules.view', 'permissions.delegate'])): ?>
                    <div class="nav-section">
                        <div class="nav-section-title">Administration</div>
                        <?php if ($can('inspections.view_all')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.inspections', 17) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.inspections.index')) ?>">
                                <?= icon('check-square') ?> <span>Inspection Register</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($canAny(['inspection_periods.view', 'schedules.view', 'system.config'])): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.inspection_periods', 23) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.inspection_periods.index')) ?>">
                                <?= icon('calendar') ?> <span>Inspection Periods</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($can('users.view')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.users', 11) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.users.index')) ?>">
                                <?= icon('people') ?> <span>Users</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($can('roles.view')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.roles', 11) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.roles.index')) ?>">
                                <?= icon('shield') ?> <span>Roles</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($canAny(['roles.view', 'permissions.delegate'])): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.permissions', 17) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.permissions.index')) ?>">
                                <?= icon('key') ?> <span>Permissions</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($can('audit.view')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.audit', 11) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.audit.index')) ?>">
                                <?= icon('journal') ?> <span>Audit trail</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($can('system.config')): ?>
                            <a class="nav-item <?= strncmp((string) $current_route, 'admin.settings', 14) === 0 ? 'active' : '' ?>" href="<?= e(route('admin.settings.index')) ?>">
                                <?= icon('sliders') ?> <span>Settings</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($isSystemAdmin): ?>
                            <a class="nav-item <?= $current_route === 'admin.guide' ? 'active' : '' ?>" href="<?= e(route('admin.guide')) ?>">
                                <?= icon('journal') ?> <span>System Guide</span>
                            </a>
                            <a class="nav-item <?= $current_route === 'admin.walkthrough' ? 'active' : '' ?>" href="<?= e(route('admin.walkthrough')) ?>">
                                <?= icon('journal') ?> <span>System Walkthrough</span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </nav>
            <div class="sidebar-footer">
                <a class="nav-item" href="<?= e(route('profile.show')) ?>">
                    <?= icon('user-grad') ?> <span><?= e($user['full_name'] ?? 'My profile') ?></span>
                </a>
                <form method="post" action="<?= e(route('auth.logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="nav-item nav-item-button"><?= icon('x') ?> <span>Sign out</span></button>
                </form>
            </div>
        </aside>
        <div class="sidebar-backdrop" data-sidebar-close aria-hidden="true"></div>
        <div class="app-main">
            <header class="app-header">
                <div class="header-left">
                    <button type="button" class="sidebar-toggle" data-sidebar-toggle
                            aria-controls="app-sidebar" aria-expanded="false" aria-label="Open navigation">
                        <?= icon('menu') ?>
                    </button>
                    <h1 class="page-title"><?= e($title ?? '') ?></h1>
                </div>
                <div class="header-right">
                    <span class="user-chip"><?= e($user['full_name'] ?? '') ?></span>
                </div>
            </header>

            <main class="app-content">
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

                <?= $content ?>
            </main>

            <?php if ($showFooter): ?>
                <footer class="app-footer">
                    <?php if ($footer !== ''): ?>
                        <span><?= e($footer) ?></span>
                    <?php endif; ?>
                    <span>Version <?= e($appVersion) ?></span>
                </footer>
            <?php endif; ?>
        </div>
    </div>

<div class="toast-stack" id="inslab-toast-stack" aria-live="polite" aria-atomic="true">
    <?php if (!empty($flash['success'])): ?>
        <div class="inslab-toast toast-success" data-static-toast role="status">
            <span class="toast-mark" aria-hidden="true">✓</span>
            <span class="toast-text"><?= e($flash['success']) ?></span>
            <button type="button" class="toast-close" data-toast-dismiss aria-label="Dismiss notification">&times;</button>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="confirm-action-modal" tabindex="-1" aria-labelledby="confirm-action-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content confirm-action-content">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <span class="confirm-action-icon" aria-hidden="true">?</span>
                    <h2 class="modal-title h5 mb-0" id="confirm-action-title">Confirm action</h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0" id="confirm-action-message">Are you sure?</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" id="confirm-action-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirm-action-accept">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= e(asset('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<?php if (in_array($current_route, ['dashboard.index', 'admin.dashboard'], true)): ?>
    <script src="<?= e(asset('assets/vendor/chartjs/chart.umd.min.js')) ?>"></script>
<?php endif; ?>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
