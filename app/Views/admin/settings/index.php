<?php
/**
 * @var array<string,array<int,array<string,mixed>>> $groups
 * @var array<int,array<string,mixed>> $settings
 * @var int $phoneMaxDigits
 * @var string $background
 * @var string $logo
 * @var int $logoSize
 * @var int $logoRadius
 * @var string $pdfMonogram
 * @var int $pdfMonogramSize
 * @var array{width:float,height:float} $pdfMonogramDimensions
 * @var array<string,array{key:string,field:string,label:string,description:string,default:bool,enabled:bool}> $pdfFilters
 * @var array<string,array{label:string,description:string,roles:array<int,string>}> $chartDefinitions
 * @var array<string,array{enabled:bool,mode:string,user_ids:array<int,int>}> $chartVisibility
 * @var array<int,array{id:int,full_name:string,email:string,role_names:string}> $chartUsers
 * @var string $appVersion
 * @var string $universityName
 * @var string $systemName
 * @var string $shortName
 * @var string $loginTagline
 * @var string $loginHeading
 * @var string $loginMessage
 * @var string $footerText
 * @var string $supportEmail
 * @var bool $showLogo
 * @var bool $showUniversity
 * @var bool $showSystem
 * @var bool $showTagline
 * @var bool $showBrandMessage
 * @var bool $showFooter
 */
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <div class="section-title">Administration</div>
        <h1 class="h4 mb-1">System settings</h1>
        <p class="small text-secondary mb-0">General policy, identity, guide access and report appearance are configured here.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <span class="badge text-bg-secondary">Version: <?= e($appVersion) ?></span>
        <span class="badge text-bg-secondary">Phone limit: <?= e((string) ($phoneMaxDigits ?? phone_max_digits())) ?> digits</span>
        <span class="badge text-bg-secondary">Split threshold: <?= e((string) max(1, min(\App\Services\LabSplitService::MAX_PCS, \App\Services\SettingService::int(\App\Services\LabSplitService::SETTING_KEY, \App\Services\LabSplitService::DEFAULT_THRESHOLD)))) ?> PCs</span>
    </div>
</div>

<div class="row g-4 pb-5">
    <div class="col-12">
        <!-- General configuration -->
        <form id="settings-form" method="post" action="<?= e(route('admin.settings.update')) ?>" novalidate>
            <?= csrf_field() ?>

            <?php foreach ($groups as $category => $rows): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-body">
                        <div class="list-toolbar mb-3">
                            <div>
                                <div class="section-title">Configuration</div>
                                <h2 class="h6 mb-0"><?= e(ucfirst(str_replace('_', ' ', (string) $category))) ?></h2>
                            </div>
                        </div>

                        <?php foreach ($rows as $row): ?>
                            <?php
                            $key = (string) $row['setting_key'];
                            $type = (string) ($row['value_type'] ?? 'string');
                            $sensitive = (int) ($row['is_sensitive'] ?? 0) === 1;
                            $value = (string) ($row['setting_value'] ?? '');
                            ?>
                            <div class="mb-3">
                                <label for="setting_<?= e(str_replace('.', '_', $key)) ?>" class="form-label">
                                    <?= e((string) ($row['label'] ?? $key)) ?>
                                </label>

                                <?php if ($sensitive): ?>
                                    <input type="text" class="form-control" id="setting_<?= e(str_replace('.', '_', $key)) ?>"
                                           value="<?= e(str_repeat('•', 12)) ?>" disabled>
                                <?php elseif ($type === 'bool'): ?>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               id="setting_<?= e(str_replace('.', '_', $key)) ?>"
                                               name="settings[<?= e($key) ?>]" value="1" <?= $value === '1' ? 'checked' : '' ?>>
                                    </div>
                                <?php elseif ($type === 'int'): ?>
                                    <?php if ($key === \App\Services\LabSplitService::SETTING_KEY): ?>
                                        <input type="number" class="form-control"
                                               id="setting_<?= e(str_replace('.', '_', $key)) ?>"
                                               name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"
                                               min="1" max="<?= e((string) \App\Services\LabSplitService::MAX_PCS) ?>">
                                    <?php else: ?>
                                        <input type="number" class="form-control"
                                               id="setting_<?= e(str_replace('.', '_', $key)) ?>"
                                               name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"
                                               min="<?= $key === 'general.phone_max_digits' ? '1' : '0' ?>"
                                               max="<?= $key === 'general.phone_max_digits' ? '30' : '100000' ?>">
                                    <?php endif; ?>
                                <?php else: ?>
                                    <input type="text" class="form-control"
                                           id="setting_<?= e(str_replace('.', '_', $key)) ?>"
                                           name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"
                                           maxlength="<?= $key === 'general.app_version' ? '64' : '255' ?>">
                                <?php endif; ?>

                                <?php if (!empty($row['description'])): ?>
                                    <div class="form-text"><?= e((string) $row['description']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="d-flex justify-content-end mb-4">
                <button type="submit" class="btn btn-primary"><?= icon('check') ?> Save general settings</button>
            </div>
        </form>

        <!-- Organisation identity and visibility -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title">Settings</div>
                <h2 class="h6">Branding &amp; identity</h2>

                <div class="identity-preview d-flex align-items-center gap-3 mb-4">
                    <?php if ($showLogo): ?>
                        <div class="logo-icon<?= $logo !== '' ? ' has-image' : '' ?>">
                            <?php if ($logo !== ''): ?>
                                <img src="<?= e(route('media.logo', ['file' => $logo])) ?>" alt="Current organisation logo">
                            <?php else: ?>
                                <?= icon('microscope') ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div>
                        <?php if ($showUniversity): ?>
                            <div class="fw-semibold"><?= e($universityName) ?></div>
                        <?php endif; ?>
                        <?php if ($showSystem): ?>
                            <div class="small text-secondary"><?= e($systemName) ?></div>
                        <?php endif; ?>
                        <?php if (!$showLogo && !$showUniversity && !$showSystem): ?>
                        <?php endif; ?>
                    </div>
                </div>

                <form id="identity-form" method="post" action="<?= e(route('admin.settings.identity')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="university_name" class="form-label">University name</label>
                            <input type="text" class="form-control" id="university_name" name="university_name"
                                   value="<?= e($universityName) ?>" maxlength="190" required>
                        </div>
                        <div class="col-md-6">
                            <label for="system_name" class="form-label">System name</label>
                            <input type="text" class="form-control" id="system_name" name="system_name"
                                   value="<?= e($systemName) ?>" maxlength="190" required>
                        </div>
                        <div class="col-md-6">
                            <label for="short_name" class="form-label">Short name (page titles)</label>
                            <input type="text" class="form-control" id="short_name" name="short_name"
                                   value="<?= e($shortName) ?>" maxlength="80" required>
                        </div>
                        <div class="col-md-6">
                            <label for="support_email" class="form-label">Support e-mail (optional)</label>
                            <input type="email" class="form-control" id="support_email" name="support_email"
                                   value="<?= e($supportEmail) ?>" maxlength="190"
                                   placeholder="support@cust.edu.pk">
                        </div>
                        <div class="col-md-6">
                            <label for="login_heading" class="form-label">Sign-in heading</label>
                            <input type="text" class="form-control" id="login_heading" name="login_heading"
                                   value="<?= e($loginHeading) ?>" maxlength="120">
                        </div>
                        <div class="col-md-6">
                            <label for="login_tagline" class="form-label">Sign-in tagline</label>
                            <input type="text" class="form-control" id="login_tagline" name="login_tagline"
                                   value="<?= e($loginTagline) ?>" maxlength="190">
                        </div>
                        <div class="col-12">
                            <label for="login_message" class="form-label">Sign-in description</label>
                            <textarea class="form-control" id="login_message" name="login_message"
                                      rows="3" maxlength="500"><?= e($loginMessage) ?></textarea>
                        </div>
                        <div class="col-12">
                            <label for="footer_text" class="form-label">Custom footer text (optional)</label>
                            <input type="text" class="form-control" id="footer_text" name="footer_text"
                                   value="<?= e($footerText) ?>" maxlength="255">
                        </div>
                    </div>

                    <hr class="my-4">

                    <h3 class="h6 text-uppercase text-secondary">Display options</h3>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_logo"
                                       name="show_logo" value="1" <?= $showLogo ? 'checked' : '' ?>>
                                <label class="form-check-label" for="show_logo">Show logo / identity icon</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_university_name"
                                       name="show_university_name" value="1" <?= $showUniversity ? 'checked' : '' ?>>
                                <label class="form-check-label" for="show_university_name">Show university name</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_system_name"
                                       name="show_system_name" value="1" <?= $showSystem ? 'checked' : '' ?>>
                                <label class="form-check-label" for="show_system_name">Show system name</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_tagline"
                                       name="show_tagline" value="1" <?= $showTagline ? 'checked' : '' ?>>
                                <label class="form-check-label" for="show_tagline">Show sign-in tagline</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_brand_message"
                                       name="show_brand_message" value="1" <?= $showBrandMessage ? 'checked' : '' ?>>
                                <label class="form-check-label" for="show_brand_message">Show sign-in description</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="show_footer"
                                       name="show_footer" value="1" <?= $showFooter ? 'checked' : '' ?>>
                                <label class="form-check-label" for="show_footer">Show footer identity</label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button type="submit" class="btn btn-outline-primary"><?= icon('check') ?> Save identity</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="list-toolbar mb-3">
                    <div>
                        <div class="section-title">Access</div>
                        <h2 class="h6 mb-0">Guides &amp; walkthrough access</h2>
                    </div>
                </div>
                <p class="small text-secondary">These switches are advisory: a non-admin user also needs the matching view permission (or an explicit grant) before a guide page opens.</p>
                <form method="post" action="<?= e(route('admin.settings.guides.update')) ?>">
                    <?= csrf_field() ?>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="guides_allow_user_guides" name="guides_allow_user_guides" value="1" <?= \App\Services\SettingService::bool('guides.allow_user_guides', false) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="guides_allow_user_guides">Allow eligible non-admin users to view their guide pages</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="guides_allow_guidelines" name="guides_allow_guidelines" value="1" <?= \App\Services\SettingService::bool('guides.allow_guidelines', false) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="guides_allow_guidelines">Allow non-admin users to view the Guidelines page</label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Save guide visibility</button>
                </form>
            </div>
        </div>

        <!-- Appearance: organisation logo used on auth screens and in the app header -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title">Settings</div>
                <h2 class="h6">Appearance &mdash; organisation logo</h2>

                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="logo-icon<?= $logo !== '' ? ' has-image' : '' ?>">
                        <?php if ($logo !== ''): ?>
                            <img src="<?= e(route('media.logo', ['file' => $logo])) ?>" alt="Current organisation logo">
                        <?php else: ?>
                            <?= icon('microscope') ?>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="fw-semibold">Current logo</div>
                        <div class="form-text mb-0">
                            <?php if ($logo !== ''): ?>
                                <code><?= e($logo) ?></code>
                                <?php if (!$showLogo): ?> &middot; hidden by display options<?php endif; ?>
                            <?php else: ?>
                                No logo uploaded &mdash; the default icon is used.
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <form method="post" action="<?= e(route('admin.settings.logo')) ?>"
                      enctype="multipart/form-data" class="mb-3">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="brand_logo" class="form-label">Upload new logo</label>
                        <input class="form-control" type="file" id="brand_logo" name="brand_logo"
                               accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><?= icon('upload') ?> Upload logo</button>
                </form>

                <form method="post" action="<?= e(route('admin.settings.logo.appearance')) ?>" class="mb-3">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label for="brand_logo_size" class="form-label">Display size (pixels)</label>
                            <input type="number" class="form-control" id="brand_logo_size" name="brand_logo_size"
                                   min="24" max="96" value="<?= e((string) $logoSize) ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="brand_logo_radius" class="form-label">Corner radius (pixels)</label>
                            <input type="number" class="form-control" id="brand_logo_radius" name="brand_logo_radius"
                                   min="0" max="40" value="<?= e((string) $logoRadius) ?>" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline-primary btn-sm mt-3">Save logo appearance</button>
                </form>

                <?php if ($logo !== ''): ?>
                    <form method="post" action="<?= e(route('admin.settings.logo.remove')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                data-confirm="Remove the uploaded logo?">
                            <?= icon('trash') ?> Remove logo
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- PDF reports: dedicated monogram instead of the glowing web logo -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title">Settings</div>
                <h2 class="h6">PDF reports &mdash; monogram</h2>

                <div class="pdf-monogram-preview mb-3">
                    <?php if ($pdfMonogram !== ''): ?>
                        <img src="<?= e(route('media.monogram', ['file' => $pdfMonogram])) ?>"
                             alt="Current PDF monogram"
                             width="<?= e((string) $pdfMonogramDimensions['width']) ?>"
                             height="<?= e((string) $pdfMonogramDimensions['height']) ?>">
                    <?php else: ?>
                        <span class="text-secondary small">No monogram uploaded &mdash; PDFs will show no image.</span>
                    <?php endif; ?>
                </div>

                <form method="post" action="<?= e(route('admin.settings.pdf-monogram')) ?>"
                      enctype="multipart/form-data" class="mb-3">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="pdf_monogram" class="form-label">Upload new PDF monogram</label>
                        <input class="form-control" type="file" id="pdf_monogram" name="pdf_monogram"
                               accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><?= icon('upload') ?> Upload monogram</button>
                </form>

                <form method="post" action="<?= e(route('admin.settings.pdf-monogram.appearance')) ?>" class="mb-3">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label for="pdf_monogram_size" class="form-label">PDF display size (points)</label>
                            <input type="number" class="form-control" id="pdf_monogram_size" name="pdf_monogram_size"
                                   min="16" max="96" value="<?= e((string) $pdfMonogramSize) ?>" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline-primary btn-sm mt-3">Save monogram size</button>
                </form>

                <?php if ($pdfMonogram !== ''): ?>
                    <div class="form-text mb-2">Current file: <code><?= e($pdfMonogram) ?></code></div>
                    <form method="post" action="<?= e(route('admin.settings.pdf-monogram.remove')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                data-confirm="Remove the PDF monogram?">
                            <?= icon('trash') ?> Remove monogram
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- PDF reports: compact, configurable filter line -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title">Settings</div>
                <h2 class="h6">PDF reports &mdash; filter details</h2>

                <form method="post" action="<?= e(route('admin.settings.pdf-filters')) ?>">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <?php foreach ($pdfFilters as $filter): ?>
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           id="<?= e($filter['field']) ?>" name="<?= e($filter['field']) ?>"
                                           value="1" <?= $filter['enabled'] ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="<?= e($filter['field']) ?>">
                                        <?= e($filter['label']) ?>
                                    </label>
                                </div>
                                <div class="form-text"><?= e($filter['description']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm mt-3">Save PDF filter settings</button>
                </form>
            </div>
        </div>

        <!-- Dashboard graphs: per-graph enable/disable and user-level audience -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title">Settings</div>
                <h2 class="h6">Dashboard graphs</h2>
                <p class="small text-secondary mb-3">
                    Enable or disable each graph. <strong>All eligible users</strong> keeps the built-in role access;
                    <strong>Selected users</strong> limits the graph to the accounts you check below.
                </p>

                <form method="post" action="<?= e(route('admin.settings.charts.update')) ?>">
                    <?= csrf_field() ?>
                    <?php foreach ($chartDefinitions as $key => $definition): ?>
                        <?php
                        $visibility = $chartVisibility[$key] ?? \App\Services\DashboardChartService::defaultVisibility();
                        $selectedIds = array_map('intval', (array) ($visibility['user_ids'] ?? []));
                        $chartSlug = preg_replace('/[^a-z0-9_]/', '_', (string) $key) ?? (string) $key;
                        ?>
                        <div class="chart-visibility-row border rounded p-3 mb-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                                <div class="min-w-0">
                                    <h3 class="h6 mb-1"><?= e((string) $definition['label']) ?></h3>
                                    <p class="small text-secondary mb-0"><?= e((string) $definition['description']) ?></p>
                                </div>
                                <div class="d-flex flex-wrap gap-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio"
                                               id="chart_<?= e($chartSlug) ?>_enabled"
                                               name="charts[<?= e((string) $key) ?>][enabled]" value="1"
                                               <?= $visibility['enabled'] ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chart_<?= e($chartSlug) ?>_enabled">Enable</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio"
                                               id="chart_<?= e($chartSlug) ?>_disabled"
                                               name="charts[<?= e((string) $key) ?>][enabled]" value="0"
                                               <?= !$visibility['enabled'] ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chart_<?= e($chartSlug) ?>_disabled">Disable</label>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3 mt-2">
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio"
                                               id="chart_<?= e($chartSlug) ?>_all"
                                               name="charts[<?= e((string) $key) ?>][mode]" value="all"
                                               <?= $visibility['mode'] === 'all' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chart_<?= e($chartSlug) ?>_all">All eligible users</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio"
                                               id="chart_<?= e($chartSlug) ?>_selected"
                                               name="charts[<?= e((string) $key) ?>][mode]" value="selected"
                                               <?= $visibility['mode'] === 'selected' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="chart_<?= e($chartSlug) ?>_selected">Selected users</label>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <details>
                                        <summary class="small fw-semibold">
                                            Choose users (<?= e((string) count($selectedIds)) ?> selected)
                                        </summary>
                                        <div class="chart-user-picker mt-2">
                                            <?php if ($chartUsers === []): ?>
                                                <p class="small text-secondary mb-0">No active accounts are available.</p>
                                            <?php else: ?>
                                                <?php foreach ($chartUsers as $chartUser): ?>
                                                    <?php $userId = (int) ($chartUser['id'] ?? 0); ?>
                                                    <?php if ($userId <= 0): ?>
                                                        <?php continue; ?>
                                                    <?php endif; ?>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox"
                                                               id="chart_user_<?= e($chartSlug) ?>_<?= e((string) $userId) ?>"
                                                               name="charts[<?= e((string) $key) ?>][user_ids][]"
                                                               value="<?= e((string) $userId) ?>"
                                                               <?= in_array($userId, $selectedIds, true) ? 'checked' : '' ?>>
                                                        <label class="form-check-label"
                                                               for="chart_user_<?= e($chartSlug) ?>_<?= e((string) $userId) ?>">
                                                            <?= e((string) $chartUser['full_name']) ?>
                                                            <span class="small text-secondary">
                                                                <?= e((string) $chartUser['email']) ?>
                                                                <?= ($chartUser['role_names'] ?? '') !== '' ? ' · ' . e((string) $chartUser['role_names']) : '' ?>
                                                            </span>
                                                        </label>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    </details>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <button type="submit" class="btn btn-primary btn-sm">Save graph visibility</button>
                </form>
            </div>
        </div>

        <!-- Appearance: full-viewport sign-in background image -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="section-title">Settings</div>
                <h2 class="h6">Appearance &mdash; sign-in background</h2>

                <?php if ($background !== ''): ?>
                    <div class="mb-3">
                        <img src="<?= e(route('media.background', ['file' => $background])) ?>"
                             alt="Current sign-in background" class="img-fluid rounded"
                             style="max-height:180px;object-fit:cover;width:100%;">
                        <div class="form-text">Current background: <code><?= e($background) ?></code></div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-secondary py-2 small" role="alert">
                        No image uploaded &mdash; the default dark gradient is used.
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(route('admin.settings.branding')) ?>"
                      enctype="multipart/form-data" class="mb-2">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="login_background" class="form-label">Upload new image</label>
                        <input class="form-control" type="file" id="login_background" name="login_background"
                               accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><?= icon('upload') ?> Upload</button>
                </form>

                <?php if ($background !== ''): ?>
                    <form method="post" action="<?= e(route('admin.settings.branding.remove')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                data-confirm="Remove the background image?">
                            <?= icon('trash') ?> Remove background
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<div class="settings-save-bar">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div class="d-flex gap-2 ms-auto">
            <button type="submit" form="identity-form" class="btn btn-outline-primary btn-sm">
                <?= icon('check') ?> Save identity
            </button>
            <button type="submit" form="settings-form" class="btn btn-primary btn-sm">
                <?= icon('check') ?> Save general settings
            </button>
        </div>
    </div>
</div>
