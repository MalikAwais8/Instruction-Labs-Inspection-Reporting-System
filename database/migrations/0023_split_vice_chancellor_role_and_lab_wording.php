<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Split the shared Director IT / Vice Chancellor role into two built-in roles.
 *
 * Existing accounts, grants and settings are preserved: Vice Chancellor accounts
 * move from `director_it` to the new `vice_chancellor` role and inherit the
 * Director IT permission set. Only exact legacy wording is rewritten.
 */
return new class extends Migration {
    private const DIRECTOR_ROLE = 'director_it';

    private const VC_ROLE = 'vice_chancellor';

    private const VC_DESIGNATION_SQL = "(u.designation LIKE '%Vice Chancellor%' OR u.designation LIKE '%VC%')";

    /**
     * @return array<int,array{table:string,column:string,old:string,new:string}>
     */
    private function wordingPairs(): array
    {
        return [
            [
                'table'  => 'roles',
                'column' => 'description',
                'old'    => 'Performs the scheduled laboratory inspections of the assigned laboratories.',
                'new'    => 'Performs the scheduled Instruction Lab inspections of the assigned Instruction Labs.',
            ],
            [
                'table'  => 'permissions',
                'column' => 'description',
                'old'    => 'Create a damage or maintenance report for a laboratory.',
                'new'    => 'Create a damage or maintenance report for an Instruction Lab.',
            ],
            [
                'table'  => 'checklist_templates',
                'column' => 'description',
                'old'    => 'Default laboratory inspection checklist.',
                'new'    => 'Default Instruction Lab inspection checklist.',
            ],
            [
                'table'  => 'checklist_items',
                'column' => 'prompt',
                'old'    => 'The number of computers in the laboratory matches the approved inventory.',
                'new'    => 'The number of computers in the Instruction Lab matches the approved inventory.',
            ],
            [
                'table'  => 'checklist_items',
                'column' => 'prompt',
                'old'    => 'The walls, floor and ceiling of the laboratory are in good condition.',
                'new'    => 'The walls, floor and ceiling of the Instruction Lab are in good condition.',
            ],
            [
                'table'  => 'checklist_items',
                'column' => 'prompt',
                'old'    => 'The laboratory is clean and free of waste.',
                'new'    => 'The Instruction Lab is clean and free of waste.',
            ],
            [
                'table'  => 'checklist_items',
                'column' => 'prompt',
                'old'    => 'The laboratory register is up to date and signed.',
                'new'    => 'The Instruction Lab register is up to date and signed.',
            ],
        ];
    }

    /**
     * @return array<int,array{old:string,new:string}>
     */
    private function summaryPairs(): array
    {
        return [
            ['old' => 'Created laboratory ', 'new' => 'Created Lab '],
            ['old' => 'Updated laboratory ', 'new' => 'Updated Lab '],
            ['old' => 'Archived laboratory ', 'new' => 'Archived Lab '],
            ['old' => 'Restored laboratory ', 'new' => 'Restored Lab '],
            ['old' => 'Deleted laboratory ', 'new' => 'Deleted Lab '],
            ['old' => 'Force-deleted laboratory ', 'new' => 'Force-deleted Lab '],
            ['old' => 'Activated laboratory ', 'new' => 'Activated Lab '],
            ['old' => 'Deactivated laboratory ', 'new' => 'Deactivated Lab '],
        ];
    }

    public function up(): void
    {
        $directorId = $this->roleId(self::DIRECTOR_ROLE);
        if ($directorId <= 0) {
            return;
        }

        Database::execute(
            'INSERT IGNORE INTO roles
                (code, name, description, is_system, hierarchy_level, is_assignable, created_at, updated_at)
             VALUES
                (:code, :name, :description, 1, 35, 1, NOW(6), NOW(6))',
            [
                'code'        => self::VC_ROLE,
                'name'        => 'Vice Chancellor',
                'description' => 'Read-only Vice Chancellor view of completion, compliance, damage and reports.',
            ]
        );

        $vcId = $this->roleId(self::VC_ROLE);
        if ($vcId <= 0) {
            return;
        }

        Database::execute(
            "UPDATE roles SET name = :name
              WHERE code = :code AND name = :old_name",
            [
                'name'     => 'Director IT',
                'code'     => self::DIRECTOR_ROLE,
                'old_name' => 'Director IT / Vice Chancellor',
            ]
        );
        Database::execute(
            'UPDATE roles SET description = :description
              WHERE code = :code AND description = :old_description',
            [
                'description'    => 'Read-only Director IT view of completion, compliance, damage and reports.',
                'code'           => self::DIRECTOR_ROLE,
                'old_description' => 'Read-only leadership view of completion, compliance, damage and reports.',
            ]
        );

        Database::execute(
            'INSERT IGNORE INTO role_permissions
                (role_id, permission_id, effect, granted_by, granted_at, revoked_at, note)
             SELECT :vc_role_id, rp.permission_id, rp.effect, rp.granted_by, rp.granted_at, rp.revoked_at, rp.note
               FROM role_permissions rp
              WHERE rp.role_id = :director_role_id',
            [
                'vc_role_id'       => $vcId,
                'director_role_id' => $directorId,
            ]
        );

        Database::execute(
            'UPDATE IGNORE user_roles ur
                JOIN users u ON u.id = ur.user_id
                SET ur.role_id = :vc_role_id
              WHERE ur.role_id = :director_role_id AND ' . self::VC_DESIGNATION_SQL,
            [
                'vc_role_id'       => $vcId,
                'director_role_id' => $directorId,
            ]
        );
        Database::execute(
            'DELETE ur FROM user_roles ur
                JOIN users u ON u.id = ur.user_id
              WHERE ur.role_id = :director_role_id AND ' . self::VC_DESIGNATION_SQL,
            ['director_role_id' => $directorId]
        );

        $this->applyWording(false);
        $this->applySummaries(false);

        \App\Services\PermissionService::flush();
    }

    public function down(): void
    {
        $directorId = $this->roleId(self::DIRECTOR_ROLE);
        $vcId = $this->roleId(self::VC_ROLE);

        if ($directorId > 0 && $vcId > 0) {
            Database::execute(
                'UPDATE IGNORE user_roles SET role_id = :director_role_id WHERE role_id = :vc_role_id',
                [
                    'director_role_id' => $directorId,
                    'vc_role_id'       => $vcId,
                ]
            );
            Database::execute(
                'DELETE FROM user_roles WHERE role_id = :vc_role_id',
                ['vc_role_id' => $vcId]
            );
            Database::execute(
                'DELETE FROM role_permissions WHERE role_id = :vc_role_id',
                ['vc_role_id' => $vcId]
            );
            Database::execute('DELETE FROM roles WHERE id = :vc_role_id', ['vc_role_id' => $vcId]);
        }

        if ($directorId > 0) {
            Database::execute(
                "UPDATE roles SET name = :name
                  WHERE code = :code AND name = :current_name",
                [
                    'name'         => 'Director IT / Vice Chancellor',
                    'code'         => self::DIRECTOR_ROLE,
                    'current_name' => 'Director IT',
                ]
            );
            Database::execute(
                'UPDATE roles SET description = :description
                  WHERE code = :code AND description = :current_description',
                [
                    'description'         => 'Read-only leadership view of completion, compliance, damage and reports.',
                    'code'                => self::DIRECTOR_ROLE,
                    'current_description' => 'Read-only Director IT view of completion, compliance, damage and reports.',
                ]
            );
        }

        $this->applyWording(true);
        $this->applySummaries(true);

        \App\Services\PermissionService::flush();
    }

    private function applyWording(bool $reverse): void
    {
        foreach ($this->wordingPairs() as $pair) {
            $old = $reverse ? $pair['new'] : $pair['old'];
            $new = $reverse ? $pair['old'] : $pair['new'];

            Database::execute(
                "UPDATE {$pair['table']} SET {$pair['column']} = :new_value WHERE {$pair['column']} = :old_value",
                [
                    'new_value' => $new,
                    'old_value' => $old,
                ]
            );
        }
    }

    private function applySummaries(bool $reverse): void
    {
        foreach ($this->summaryPairs() as $pair) {
            $old = $reverse ? $pair['new'] : $pair['old'];
            $new = $reverse ? $pair['old'] : $pair['new'];

            Database::execute(
                'UPDATE audit_logs
                    SET summary = CONCAT(:new_prefix, SUBSTRING(summary, LENGTH(:old_prefix) + 1))
                  WHERE summary LIKE :pattern',
                [
                    'new_prefix' => $new,
                    'old_prefix' => $old,
                    'pattern'    => $old . '%',
                ]
            );
        }
    }

    private function roleId(string $code): int
    {
        $id = Database::fetchValue('SELECT id FROM roles WHERE code = :code', ['code' => $code]);

        return $id === null || $id === false ? 0 : (int) $id;
    }
};
