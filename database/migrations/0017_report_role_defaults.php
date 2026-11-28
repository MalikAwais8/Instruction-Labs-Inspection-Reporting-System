<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Director IT / VC are shared-report viewers by default.
 *
 * Remove only the old out-of-the-box role grants. A grant added later by a
 * System Administrator has a different note and is deliberately preserved.
 */
return new class extends Migration {
    public function up(): void
    {
        Database::execute(
            'DELETE rp FROM role_permissions rp
             JOIN roles r ON r.id = rp.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE r.code = :role
               AND p.code IN (:generate, :export, :share)
               AND rp.note = :note',
            [
                'role'     => 'director_it',
                'generate' => 'reports.generate',
                'export'   => 'reports.export',
                'share'    => 'reports.share',
                'note'     => 'Out-of-the-box role grant.',
            ]
        );

        Database::execute(
            'INSERT INTO system_settings
                (setting_key, setting_value, value_type, category, created_at, updated_at)
             VALUES
                (:key, \'1\', \'int\', \'internal\', NOW(6), NOW(6))
             ON DUPLICATE KEY UPDATE
                setting_value = CAST(setting_value AS UNSIGNED) + 1,
                updated_at = NOW(6)',
            ['key' => 'internal.permission_version']
        );
    }

    public function down(): void
    {
        // Re-running the role seeder restores the documented defaults.
    }
};
