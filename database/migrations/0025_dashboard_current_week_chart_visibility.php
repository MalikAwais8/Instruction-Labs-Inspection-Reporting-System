<?php

declare(strict_types=1);

use App\Services\DashboardChartService;
use App\Support\Database;
use App\Support\Migration;

/**
 * Add the managed visibility setting for the current-week combined chart.
 *
 * INSERT IGNORE keeps any administrator choice made after migration 0024;
 * only fresh installs receive the enabled default.
 */
return new class extends Migration {
    private const CHART_KEY = 'current_week_overview';

    public function up(): void
    {
        $definition = DashboardChartService::definitions()[self::CHART_KEY] ?? null;
        if ($definition === null) {
            return;
        }

        Database::execute(
            'INSERT IGNORE INTO system_settings
                (setting_key, setting_value, value_type, category, label, description, is_sensitive, created_at, updated_at)
             VALUES
                (:key, :value, \'json\', \'dashboard\', :label, :description, 0, NOW(6), NOW(6))',
            [
                'key'         => DashboardChartService::settingKey(self::CHART_KEY),
                'value'       => json_encode(
                    DashboardChartService::defaultVisibility(),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                'label'       => $definition['label'],
                'description' => $definition['description'],
            ]
        );

        \App\Services\SettingService::flush();
    }

    public function down(): void
    {
        Database::execute(
            'DELETE FROM system_settings WHERE setting_key = :key',
            ['key' => DashboardChartService::settingKey(self::CHART_KEY)]
        );

        \App\Services\SettingService::flush();
    }
};
