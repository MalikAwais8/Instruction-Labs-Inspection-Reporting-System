<?php

declare(strict_types=1);

use App\Services\DashboardChartService;
use App\Support\Database;
use App\Support\Migration;

/**
 * Install the managed settings that control dashboard graph visibility.
 *
 * Defaults preserve the existing audiences; the lab workload graph is added
 * for Manager IT and System Administrators alongside the leadership roles.
 * Existing rows are never overwritten, so administrator choices survive later
 * migrations.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach (DashboardChartService::definitions() as $key => $definition) {
            Database::execute(
                'INSERT IGNORE INTO system_settings
                    (setting_key, setting_value, value_type, category, label, description, is_sensitive, created_at, updated_at)
                 VALUES
                    (:key, :value, \'json\', \'dashboard\', :label, :description, 0, NOW(6), NOW(6))',
                [
                    'key'         => DashboardChartService::settingKey($key),
                    'value'       => json_encode(
                        DashboardChartService::defaultVisibility(),
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ),
                    'label'       => $definition['label'],
                    'description' => $definition['description'],
                ]
            );
        }

        \App\Services\SettingService::flush();
    }

    public function down(): void
    {
        foreach (array_keys(DashboardChartService::definitions()) as $key) {
            Database::execute(
                'DELETE FROM system_settings WHERE setting_key = :key',
                ['key' => DashboardChartService::settingKey($key)]
            );
        }

        \App\Services\SettingService::flush();
    }
};
