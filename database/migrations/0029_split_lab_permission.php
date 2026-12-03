<?php

declare(strict_types=1);

use App\Models\PermissionRepository;
use App\Services\PermissionService;
use App\Support\Database;
use App\Support\Migration;

/**
 * Gate the split-lab assignment feature behind its own permission.
 *
 * Splitting a lab stays an administrator-level capability. The system
 * administrator role receives it out of the box; a system owner can delegate
 * `assignments.split` to another role (for example Manager IT) or directly to
 * an account from the permission registry. Accounts without the permission do
 * not see the split action and the split routes return 403.
 *
 * The permission row itself is projected from config/permissions.php so the
 * registry stays the single source of truth. Existing grants are never
 * overwritten.
 */
return new class extends Migration {
    private const PERMISSION = 'assignments.split';

    private const NOTE = 'Out-of-the-box administrator grant.';

    public function up(): void
    {
        (new PermissionRepository())->syncFromRegistry((array) config('permissions', []));

        $roleId = Database::fetchValue("SELECT id FROM roles WHERE code = 'system_administrator'");
        $permissionId = Database::fetchValue(
            'SELECT id FROM permissions WHERE code = :code',
            ['code' => self::PERMISSION]
        );

        if ($roleId !== null && $roleId !== false && $permissionId !== null && $permissionId !== false) {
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

        PermissionService::flush();
    }

    public function down(): void
    {
        Database::execute(
            'DELETE rp FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE p.code = :code AND rp.note = :note',
            ['code' => self::PERMISSION, 'note' => self::NOTE]
        );

        PermissionService::flush();
    }
};
