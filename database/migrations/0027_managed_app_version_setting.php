<?php

declare(strict_types=1);

use App\Services\SettingService;
use App\Support\Config;
use App\Support\Database;
use App\Support\Migration;

/**
 * Add the administrator-managed application version setting.
 *
 * The value is seeded from APP_VERSION, but an existing administrator choice
 * is never overwritten. The label and description are refreshed so the field
 * appears correctly in Admin -> Settings after an upgrade.
 */
return new class extends Migration {
    private const KEY = SettingService::APP_VERSION_KEY;

    public function up(): void
    {
        Database::execute(
            'INSERT INTO system_settings
                (setting_key, setting_value, value_type, category, label, description, is_sensitive, created_at, updated_at)
             VALUES
                (:key, :value, \'string\', \'general\', :label, :description, 0, NOW(6), NOW(6))
             ON DUPLICATE KEY UPDATE value_type = VALUES(value_type), category = VALUES(category),
                label = VALUES(label), description = VALUES(description)',
            [
                'key'         => self::KEY,
                'value'       => (string) Config::get('app.version', '0.1.0'),
                'label'       => 'Application version',
                'description' => 'Shown in the footer and admin screens. Use a short label such as 1.0.0 or v2.3.1.',
            ]
        );

        SettingService::flush();
    }

    public function down(): void
    {
        Database::execute(
            'DELETE FROM system_settings WHERE setting_key = :key',
            ['key' => self::KEY]
        );

        SettingService::flush();
    }
};
