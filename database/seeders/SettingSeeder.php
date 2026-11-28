<?php

declare(strict_types=1);

use App\Services\DashboardChartService;
use App\Services\PdfSettings;
use App\Services\SettingService;
use App\Support\Config;
use App\Support\Seeder;

/**
 * Baseline system settings.
 *
 * The settings table holds the values an administrator may change at runtime;
 * the environment file keeps only the deployment-level values.
 */
return new class extends Seeder {
    public function run(): void
    {
        $domains = (array) Config::get('security.allowed_email_domains', ['cust.edu.pk']);

        $settings = [
            'general.university_name'                 => (string) Config::get('app.name', 'University IT Lab Inspection & Reporting System'),
            'general.timezone'                        => (string) Config::get('app.timezone', 'Asia/Karachi'),
            'general.allowed_email_domains'           => implode(',', $domains),
            'general.default_locale'                  => 'en',
            'general.phone_max_digits'                => 11,
            SettingService::APP_VERSION_KEY            => (string) Config::get('app.version', '0.1.0'),
            'inspection.damage_required_on_fail'      => true,
            'inspection.reinspection_blocks_completion' => true,
            'inspection.retain_previous_assignee_access' => false,
            'report.default_format'                   => 'pdf',
            'report.share_link_default_expiry_hours'  => 168,
            PdfSettings::MONOGRAM_KEY                 => '',
            PdfSettings::MONOGRAM_SIZE_KEY            => PdfSettings::MONOGRAM_SIZE_DEFAULT,
        ];

        foreach (PdfSettings::FILTERS as $definition) {
            $settings[$definition['key']] = $definition['default'];
        }

        foreach (DashboardChartService::definitions() as $key => $definition) {
            $settings[DashboardChartService::settingKey($key)] = DashboardChartService::defaultVisibility();
        }

        SettingService::setMany($settings);
    }
};
