<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SettingRepository;
use App\Services\AuditService;
use App\Services\DashboardChartService;
use App\Services\PdfSettings;
use App\Services\SettingService;
use App\Support\HttpException;
use App\Support\Session;

/**
 * System settings and authentication-page branding.
 */
final class SettingsController extends Controller
{
    /** Maximum size of an uploaded branding image. */
    private const MAX_UPLOAD_BYTES = 4194304; // 4 MB

    private const BRANDING_DIRECTORY = 'branding';

    private const IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    /** Settings edited in their own cards rather than the generic form. */
    private const MANAGED_KEYS = [
        'general.university_name',
        'general.system_name',
        'general.short_name',
        'general.login_tagline',
        'general.login_heading',
        'general.login_message',
        'general.footer_text',
        'general.support_email',
        'general.show_logo',
        'general.show_university_name',
        'general.show_system_name',
        'general.show_tagline',
        'general.show_brand_message',
        'general.show_footer',
        'general.login_background',
        'general.brand_logo',
        'general.brand_logo_size',
        'general.brand_logo_radius',
        'report.pdf_monogram',
        'report.pdf_monogram_size',
        'report.pdf_filter_period',
        'report.pdf_filter_block',
        'report.pdf_filter_lab',
        'report.pdf_filter_executive',
        'report.pdf_filter_status',
        'report.pdf_filter_result',
        'guides.allow_user_guides',
        'guides.allow_guidelines',
    ];

    public function index()
    {
        $settings = (new SettingRepository())->grouped();
        $chartService = new DashboardChartService();

        $groups = [];
        $chartVisibility = [];

        foreach ($settings as $row) {
            $key = (string) ($row['setting_key'] ?? '');

            if ($this->managedElsewhere($key)) {
                continue;
            }

            $groups[(string) ($row['category'] ?? 'general')][] = $row;
        }

        foreach (DashboardChartService::definitions() as $key => $definition) {
            $chartVisibility[$key] = $chartService->visibility($key);
        }

        return $this->view('admin/settings/index', array_merge([
            'title'            => 'System settings',
            'groups'           => $groups,
            'settings'         => $settings,
            'chartDefinitions' => DashboardChartService::definitions(),
            'chartVisibility'  => $chartVisibility,
            'chartUsers'       => $chartService->users(),
            'background'    => (string) SettingService::get('general.login_background', ''),
            'logo'          => (string) SettingService::get('general.brand_logo', ''),
            'logoSize'      => $this->logoSize(),
            'logoRadius'    => $this->logoRadius(),
            'pdfMonogram'   => PdfSettings::monogramFile(),
            'pdfMonogramSize' => PdfSettings::monogramSize(),
            'pdfMonogramDimensions' => PdfSettings::monogramDimensions(),
            'pdfFilters'    => PdfSettings::filterDefinitions(),
            'phoneMaxDigits' => phone_max_digits(),
            'appVersion'    => SettingService::appVersion(),
        ], $this->identityData()));
    }

    public function update()
    {
        $repository = new SettingRepository();
        $known = $repository->grouped();

        $values = [];
        $labels = [];
        $submittedSettings = $this->post('settings', []);
        $submittedSettings = is_array($submittedSettings) ? $submittedSettings : [];

        foreach ($known as $row) {
            $key = (string) $row['setting_key'];

            if ((int) ($row['is_sensitive'] ?? 0) === 1 || $this->managedElsewhere($key)) {
                continue;
            }

            $type = (string) ($row['value_type'] ?? 'string');
            $submitted = $submittedSettings[$key] ?? null;

            if ($submitted === null) {
                continue;
            }

            if ($type === 'bool') {
                $values[$key] = in_array((string) $submitted, ['1', 'true', 'yes', 'on'], true);
                continue;
            }

            if ($type === 'int') {
                $values[$key] = (int) $submitted;
                continue;
            }

            $values[$key] = trim((string) $submitted);
            $labels[$key] = (string) ($row['label'] ?? $key);
        }

        if ($values === []) {
            Session::flash('error', 'No settings were submitted.');

            return $this->redirect('admin.settings.index');
        }

        $validator = $this->validate($values, [
            'general.allowed_email_domains' => 'required|string|max:255',
            'general.timezone'              => 'required|string|max:64',
            'general.app_version'           => 'required|string|max:64|regex:/^[A-Za-z0-9][A-Za-z0-9._+-]{0,63}$/',
        ], $labels);

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.settings.index');
        }

        $domains = array_values(array_filter(array_map('trim', explode(',', (string) $values['general.allowed_email_domains']))));
        $values['general.allowed_email_domains'] = implode(',', $domains);

        $timezone = (string) $values['general.timezone'];

        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            Session::flash('error', 'The timezone "' . $timezone . '" is not known.');

            return $this->redirect('admin.settings.index');
        }

        if (isset($values['general.phone_max_digits'])) {
            $maxDigits = (int) $values['general.phone_max_digits'];

            if ($maxDigits < 1 || $maxDigits > 30) {
                Session::flash('error', 'Phone number digit limit must be between 1 and 30.');

                return $this->redirect('admin.settings.index');
            }

            $values['general.phone_max_digits'] = $maxDigits;
        }

        if (isset($values[\App\Services\LabSplitService::SETTING_KEY])) {
            $splitThreshold = (int) $values[\App\Services\LabSplitService::SETTING_KEY];

            if ($splitThreshold < 1 || $splitThreshold > \App\Services\LabSplitService::MAX_PCS) {
                Session::flash(
                    'error',
                    'The split lab PC threshold must be between 1 and ' . \App\Services\LabSplitService::MAX_PCS . '.'
                );

                return $this->redirect('admin.settings.index');
            }

            $values[\App\Services\LabSplitService::SETTING_KEY] = $splitThreshold;
        }

        SettingService::setMany($values, $this->userId());

        AuditService::log(
            'settings.updated',
            'settings',
            null,
            'Updated system settings',
            ['keys' => array_keys($values)],
            'notice'
        );

        Session::flash('success', 'The settings have been saved.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Update the organisation names and which identity elements are displayed.
     */
    public function updateIdentity()
    {
        $values = [
            'general.university_name'      => trim((string) $this->post('university_name', '')),
            'general.system_name'          => trim((string) $this->post('system_name', '')),
            'general.short_name'           => trim((string) $this->post('short_name', '')),
            'general.login_tagline'        => trim((string) $this->post('login_tagline', '')),
            'general.login_heading'        => trim((string) $this->post('login_heading', '')),
            'general.login_message'        => trim((string) $this->post('login_message', '')),
            'general.footer_text'          => trim((string) $this->post('footer_text', '')),
            'general.support_email'        => trim((string) $this->post('support_email', '')),
            'general.show_logo'            => $this->post('show_logo') ? true : false,
            'general.show_university_name' => $this->post('show_university_name') ? true : false,
            'general.show_system_name'     => $this->post('show_system_name') ? true : false,
            'general.show_tagline'         => $this->post('show_tagline') ? true : false,
            'general.show_brand_message'   => $this->post('show_brand_message') ? true : false,
            'general.show_footer'          => $this->post('show_footer') ? true : false,
        ];

        $validator = $this->validate([
            'university_name' => $values['general.university_name'],
            'system_name'     => $values['general.system_name'],
            'short_name'      => $values['general.short_name'],
            'support_email'   => $values['general.support_email'],
        ], [
            'university_name' => 'required|string|max:190',
            'system_name'     => 'required|string|max:190',
            'short_name'      => 'required|string|max:80',
            'support_email'   => 'email|max:190',
        ], [
            'university_name' => 'University name',
            'system_name'     => 'System name',
            'short_name'      => 'Short name',
            'support_email'   => 'Support e-mail',
        ]);

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.settings.index');
        }

        SettingService::setMany($values, $this->userId());

        AuditService::log(
            'settings.identity.updated',
            'settings',
            null,
            'Updated organisation identity and display settings',
            ['keys' => array_keys($values)],
            'notice'
        );

        Session::flash('success', 'The organisation identity settings have been saved.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Upload a new full-viewport background image for the sign-in page.
     */
    public function brandingUpload()
    {
        $image = $this->receiveImage('login_background', 'login-bg-');

        if ($image === null) {
            return $this->redirect('admin.settings.index');
        }

        $directory = $this->ensureBrandingDirectory();

        if ($directory === null) {
            return $this->redirect('admin.settings.index');
        }

        if (!$this->storeImage($image, $directory)) {
            return $this->redirect('admin.settings.index');
        }

        $previous = (string) SettingService::get('general.login_background', '');
        $this->deleteImage($directory, $previous);

        SettingService::set('general.login_background', $image['name'], $this->userId());

        AuditService::log(
            'settings.branding.updated',
            'settings',
            null,
            'Updated the sign-in background image',
            ['file' => $image['name'], 'bytes' => $image['bytes']],
            'notice'
        );

        Session::flash('success', 'The sign-in background image has been updated.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Remove the uploaded background (falls back to the default gradient).
     */
    public function brandingRemove()
    {
        $current = (string) SettingService::get('general.login_background', '');

        if ($current === '') {
            Session::flash('info', 'No background image is currently set.');

            return $this->redirect('admin.settings.index');
        }

        $directory = STORAGE_PATH . '/uploads/' . self::BRANDING_DIRECTORY;
        $this->deleteImage($directory, $current);

        SettingService::set('general.login_background', '', $this->userId());

        AuditService::log(
            'settings.branding.removed',
            'settings',
            null,
            'Removed the sign-in background image',
            ['file' => $current],
            'notice'
        );

        Session::flash('success', 'The background image has been removed.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Upload the organisation logo used on authentication screens and in the app header.
     */
    public function logoUpload()
    {
        $image = $this->receiveImage('brand_logo', 'logo-');

        if ($image === null) {
            return $this->redirect('admin.settings.index');
        }

        $directory = $this->ensureBrandingDirectory();

        if ($directory === null) {
            return $this->redirect('admin.settings.index');
        }

        if (!$this->storeImage($image, $directory)) {
            return $this->redirect('admin.settings.index');
        }

        $previous = (string) SettingService::get('general.brand_logo', '');
        $this->deleteImage($directory, $previous);

        SettingService::set('general.brand_logo', $image['name'], $this->userId());

        AuditService::log(
            'settings.logo.updated',
            'settings',
            null,
            'Updated the organisation logo',
            ['file' => $image['name'], 'bytes' => $image['bytes']],
            'notice'
        );

        Session::flash('success', 'The logo has been uploaded. Adjust its size below if needed.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Remove the uploaded logo (the default icon is used again).
     */
    public function logoRemove()
    {
        $current = (string) SettingService::get('general.brand_logo', '');

        if ($current === '') {
            Session::flash('info', 'No logo is currently uploaded.');

            return $this->redirect('admin.settings.index');
        }

        $directory = STORAGE_PATH . '/uploads/' . self::BRANDING_DIRECTORY;
        $this->deleteImage($directory, $current);

        SettingService::set('general.brand_logo', '', $this->userId());

        AuditService::log(
            'settings.logo.removed',
            'settings',
            null,
            'Removed the organisation logo',
            ['file' => $current],
            'notice'
        );

        Session::flash('success', 'The logo has been removed.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Persist the display size and corner radius of the uploaded logo.
     */
    public function updateLogoAppearance()
    {
        $size = $this->logoSize((int) $this->post('brand_logo_size', 48));
        $radius = $this->logoRadius((int) $this->post('brand_logo_radius', 14));

        SettingService::set('general.brand_logo_size', $size, $this->userId());
        SettingService::set('general.brand_logo_radius', $radius, $this->userId());

        AuditService::log(
            'settings.logo.appearance',
            'settings',
            null,
            'Updated logo display settings',
            ['size' => $size, 'radius' => $radius],
            'notice'
        );

        Session::flash('success', 'The logo display settings have been saved.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Upload the dedicated monogram embedded in generated PDF reports.
     */
    public function pdfMonogramUpload()
    {
        $image = $this->receiveImage('pdf_monogram', 'pdf-monogram-');

        if ($image === null) {
            return $this->redirect('admin.settings.index');
        }

        $directory = $this->ensureBrandingDirectory();

        if ($directory === null) {
            return $this->redirect('admin.settings.index');
        }

        if (!$this->storeImage($image, $directory)) {
            return $this->redirect('admin.settings.index');
        }

        $previous = PdfSettings::monogramFile();
        $this->deleteImage($directory, $previous);

        SettingService::set(PdfSettings::MONOGRAM_KEY, $image['name'], $this->userId());

        AuditService::log(
            'settings.pdf_monogram.updated',
            'settings',
            null,
            'Updated the PDF report monogram',
            ['file' => $image['name'], 'bytes' => $image['bytes']],
            'notice'
        );

        Session::flash('success', 'The PDF monogram has been uploaded.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Remove the PDF monogram. PDF reports then show no image at the top.
     */
    public function pdfMonogramRemove()
    {
        $current = PdfSettings::monogramFile();

        if ($current === '') {
            Session::flash('info', 'No PDF monogram is currently uploaded.');

            return $this->redirect('admin.settings.index');
        }

        $directory = STORAGE_PATH . '/uploads/' . self::BRANDING_DIRECTORY;
        $this->deleteImage($directory, $current);

        SettingService::set(PdfSettings::MONOGRAM_KEY, '', $this->userId());

        AuditService::log(
            'settings.pdf_monogram.removed',
            'settings',
            null,
            'Removed the PDF report monogram',
            ['file' => $current],
            'notice'
        );

        Session::flash('success', 'The PDF monogram has been removed.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Persist the print size of the PDF monogram.
     */
    public function updatePdfMonogramAppearance()
    {
        $size = PdfSettings::monogramSize((int) $this->post('pdf_monogram_size', PdfSettings::MONOGRAM_SIZE_DEFAULT));

        SettingService::set(PdfSettings::MONOGRAM_SIZE_KEY, $size, $this->userId());

        AuditService::log(
            'settings.pdf_monogram.appearance',
            'settings',
            null,
            'Updated the PDF monogram display size',
            ['size' => $size],
            'notice'
        );

        Session::flash('success', 'The PDF monogram size has been saved.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Choose which filter fields appear in the compact PDF filter line.
     */
    public function updatePdfFilters()
    {
        $values = [];

        foreach (PdfSettings::FILTERS as $definition) {
            $values[$definition['key']] = (bool) $this->post($definition['field']);
        }

        SettingService::setMany($values, $this->userId());

        AuditService::log(
            'settings.pdf_filters.updated',
            'settings',
            null,
            'Updated PDF report filter visibility',
            ['enabled' => array_keys(array_filter($values))],
            'notice'
        );

        Session::flash('success', 'The PDF filter settings have been saved.');

        return $this->redirect('admin.settings.index');
    }

    /**
     * Enable, disable and selectively expose dashboard graphs.
     *
     * Every graph is saved on every submit so an unchecked radio explicitly
     * disables it rather than leaving a stale enabled value behind.
     */
    public function updateCharts()
    {
        $submitted = $this->post('charts', []);
        $submitted = is_array($submitted) ? $submitted : [];

        $values = [];
        $enabledKeys = [];

        foreach (array_keys(DashboardChartService::definitions()) as $key) {
            $entry = $submitted[$key] ?? [];
            $visibility = DashboardChartService::normalizeVisibility(is_array($entry) ? $entry : []);

            $values[DashboardChartService::settingKey($key)] = $visibility;
            if ($visibility['enabled']) {
                $enabledKeys[] = $key;
            }
        }

        SettingService::setMany($values, $this->userId());

        AuditService::log(
            'settings.dashboard_charts.updated',
            'settings',
            null,
            'Updated dashboard graph visibility',
            ['enabled' => $enabledKeys],
            'notice'
        );

        Session::flash('success', 'Dashboard graph visibility has been saved.');

        return $this->redirect('admin.settings.index');
    }

    public function updateGuides()
    {
        if (!$this->canAny(['system.config', 'settings.guides.manage'])) {
            throw new HttpException(403, 'You do not have access to guide visibility settings.');
        }

        $userGuidesEnabled = $this->post('guides_allow_user_guides') ? '1' : '0';
        $guidelinesEnabled = $this->post('guides_allow_guidelines') ? '1' : '0';

        SettingService::setMany([
            'guides.allow_user_guides' => $userGuidesEnabled,
            'guides.allow_guidelines'  => $guidelinesEnabled,
        ], $this->userId());

        AuditService::log(
            'settings.guides.updated',
            'settings',
            null,
            'Updated guide and Guidelines visibility settings',
            [
                'guides.allow_user_guides' => $userGuidesEnabled,
                'guides.allow_guidelines'  => $guidelinesEnabled,
            ],
            'notice'
        );

        $message = 'User guide pages and Guidelines are now limited to system administrators.';
        if ($userGuidesEnabled === '1' && $guidelinesEnabled === '1') {
            $message = 'User guide pages and Guidelines are now visible to non-admin users.';
        } elseif ($userGuidesEnabled === '1') {
            $message = 'User guide pages are now visible to eligible non-admin users; Guidelines remain limited to system administrators.';
        } elseif ($guidelinesEnabled === '1') {
            $message = 'Guidelines are now visible to non-admin users; user guide pages remain limited to system administrators.';
        }

        Session::flash('success', $message);

        return $this->redirect('admin.settings.index');
    }

    private function managedElsewhere(string $key): bool
    {
        return str_starts_with($key, 'internal.')
            || str_starts_with($key, DashboardChartService::SETTING_PREFIX)
            || in_array($key, self::MANAGED_KEYS, true);
    }

    /**
     * @return array<string,mixed>
     */
    private function identityData(): array
    {
        return [
            'universityName'   => SettingService::universityName(),
            'systemName'       => SettingService::systemName(),
            'shortName'        => SettingService::shortName(),
            'loginTagline'     => (string) SettingService::get('general.login_tagline', 'Instructional Lab Inspection'),
            'loginHeading'     => (string) SettingService::get('general.login_heading', 'LabInspector'),
            'loginMessage'     => (string) SettingService::get('general.login_message', 'Secure access for authorized inspectors, lab managers, and faculty. Review, audit, and certify instructional labs across campus.'),
            'footerText'       => (string) SettingService::get('general.footer_text', ''),
            'supportEmail'     => (string) SettingService::get('general.support_email', ''),
            'showLogo'         => SettingService::bool('general.show_logo', true),
            'showUniversity'   => SettingService::bool('general.show_university_name', true),
            'showSystem'       => SettingService::bool('general.show_system_name', true),
            'showTagline'      => SettingService::bool('general.show_tagline', true),
            'showBrandMessage' => SettingService::bool('general.show_brand_message', true),
            'showFooter'       => SettingService::bool('general.show_footer', true),
        ];
    }

    private function logoSize(?int $value = null): int
    {
        $value ??= SettingService::int('general.brand_logo_size', 48);

        return max(24, min(96, $value));
    }

    private function logoRadius(?int $value = null): int
    {
        $value ??= SettingService::int('general.brand_logo_radius', 14);

        return max(0, min(40, $value));
    }

    /**
     * Validate an uploaded image without moving it yet.
     *
     * @return array{tmp:string,name:string,bytes:int}|null
     */
    private function receiveImage(string $field, string $prefix): ?array
    {
        $file = $this->request->file($field);

        if ($file === null) {
            Session::flash('error', 'No image was received. Choose a JPG, PNG or WebP file up to 4 MB.');

            return null;
        }

        if ((int) $file['size'] > self::MAX_UPLOAD_BYTES) {
            Session::flash('error', 'The image is larger than 4 MB. Please resize it and try again.');

            return null;
        }

        // Real content check: the file must decode as an image of an allowed type.
        $info = @getimagesize((string) $file['tmp_name']);

        if ($info === false) {
            Session::flash('error', 'The uploaded file is not a valid image.');

            return null;
        }

        $type = (int) ($info[2] ?? 0);

        if (!isset(self::IMAGE_TYPES[$type])) {
            Session::flash('error', 'Only JPG, PNG and WebP images can be used.');

            return null;
        }

        return [
            'tmp'   => (string) $file['tmp_name'],
            'name'  => $prefix . bin2hex(random_bytes(8)) . '.' . self::IMAGE_TYPES[$type],
            'bytes' => (int) $file['size'],
        ];
    }

    private function ensureBrandingDirectory(): ?string
    {
        $directory = STORAGE_PATH . '/uploads/' . self::BRANDING_DIRECTORY;

        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            Session::flash('error', 'The upload directory could not be prepared.');

            return null;
        }

        return $directory;
    }

    /**
     * @param array{tmp:string,name:string,bytes:int} $image
     */
    private function storeImage(array $image, string $directory): bool
    {
        $destination = $directory . '/' . $image['name'];

        if (!move_uploaded_file($image['tmp'], $destination)) {
            Session::flash('error', 'The image could not be stored. Please try again.');

            return false;
        }

        @chmod($destination, 0644);

        return true;
    }

    private function deleteImage(string $directory, string $file): void
    {
        if ($file === '' || !preg_match('/^[A-Za-z0-9._-]{1,120}\.(?:jpg|jpeg|png|webp)$/i', $file)) {
            return;
        }

        $path = $directory . '/' . $file;

        if (is_file($path)) {
            @unlink($path);
        }
    }
}
