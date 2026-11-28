<?php

declare(strict_types=1);

use App\Models\PermissionRepository;
use App\Support\Database;
use App\Support\Migration;

/**
 * Make guide visibility permissions and the phone digit limit configurable.
 *
 * The permission rows are projected from config/permissions.php so the registry
 * stays the single source of truth. Existing grants, settings and user records
 * are never removed or overwritten; this migration only adds missing rows and
 * installs the default permission grants for the built-in roles.
 */
return new class extends Migration {
    private const NOTE = 'Out-of-the-box role grant.';

    public function up(): void
    {
        (new PermissionRepository())->syncFromRegistry((array) config('permissions', []));

        $defaults = [
            'it_executive'         => ['guides.view_guidelines', 'guides.view_user_guides'],
            'manager_it'           => ['guides.view_guidelines', 'guides.view_user_guides'],
            'director_it'          => ['guides.view_guidelines', 'guides.view_user_guides'],
            'system_administrator' => ['guides.view_guidelines', 'guides.view_user_guides', 'settings.guides.manage'],
        ];

        foreach ($defaults as $roleCode => $permissionCodes) {
            $roleId = Database::fetchValue('SELECT id FROM roles WHERE code = :code', ['code' => $roleCode]);

            if ($roleId === null || $roleId === false) {
                continue;
            }

            foreach ($permissionCodes as $permissionCode) {
                $permissionId = Database::fetchValue(
                    'SELECT id FROM permissions WHERE code = :code',
                    ['code' => $permissionCode]
                );

                if ($permissionId === null || $permissionId === false) {
                    continue;
                }

                Database::execute(
                    'INSERT INTO role_permissions
                        (role_id, permission_id, effect, granted_at, revoked_at, note)
                     VALUES
                        (:role_id, :permission_id, \'allow\', NOW(6), NULL, :note)
                     ON DUPLICATE KEY UPDATE note = note',
                    [
                        'role_id'       => (int) $roleId,
                        'permission_id' => (int) $permissionId,
                        'note'          => self::NOTE,
                    ]
                );
            }
        }

        Database::execute(
            'INSERT INTO system_settings
                (setting_key, setting_value, value_type, category, label, description, is_sensitive, created_at, updated_at)
             VALUES
                (:key, :value, \'int\', \'general\', :label, :description, 0, NOW(6), NOW(6))
             ON DUPLICATE KEY UPDATE value_type = VALUES(value_type), label = VALUES(label),
                description = VALUES(description)',
            [
                'key'         => 'general.phone_max_digits',
                'value'       => '11',
                'label'       => 'Phone number digit limit',
                'description' => 'Maximum number of digits accepted in a phone number. Increase this limit to accept longer numbers, up to 30 digits.',
            ]
        );

        \App\Services\PermissionService::flush();
        \App\Services\SettingService::flush();
    }

    public function down(): void
    {
        Database::execute(
            'DELETE rp FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE p.code IN (:guidelines, :user_guides, :manage) AND rp.note = :note',
            [
                'guidelines'  => 'guides.view_guidelines',
                'user_guides' => 'guides.view_user_guides',
                'manage'      => 'settings.guides.manage',
                'note'        => self::NOTE,
            ]
        );

        Database::execute(
            'DELETE FROM system_settings WHERE setting_key = :key',
            ['key' => 'general.phone_max_digits']
        );

        \App\Services\PermissionService::flush();
        \App\Services\SettingService::flush();
    }
};
