<?php

declare(strict_types=1);

use App\Models\PermissionRepository;
use App\Models\RoleRepository;
use App\Support\Seeder;

/**
 * Out-of-the-box roles and their permission sets.
 *
 * The matrix is the one documented in docs/04-permissions.md section 3.
 * Permissions marked "(opt)" there are deliberately NOT granted by default:
 * they can only be conferred by an explicit delegation.
 */
return new class extends Seeder {
    /**
     * The out-of-the-box roles and their permission sets.
     *
     * @return array<string,array{name:string,description:string,level:int,permissions:array<int,string>}>
     */
    private function definitions(): array
    {
        return [
        'it_executive' => [
            'name'        => 'IT Executive',
            'description' => 'Performs the scheduled Instruction Lab inspections of the assigned Instruction Labs.',
            'level'       => 10,
            'permissions' => [
                'blocks.view',
                'labs.view',
                'assignments.view',
                'checklists.view',
                'schedules.view',
                'inspections.view_own',
                'inspections.submit',
                'damage.view_own',
                'damage.report',
                'reports.view',
                'reports.view_shared',
                'reports.delete_own',
                'guides.view_guidelines',
                'guides.view_user_guides',
            ],
        ],
        'manager_it' => [
            'name'        => 'Manager IT',
            'description' => 'Operates the inspection programme university-wide: registers, damage workflow and reporting.',
            'level'       => 20,
            'permissions' => [
                'blocks.view',
                'labs.view',
                'assignments.view',
                'checklists.view',
                'schedules.view',
                'inspections.view_own',
                'inspections.view_all',
                'inspections.correct',
                'inspections.reinspect',
                'damage.view_own',
                'damage.view_all',
                'damage.manage',
                'damage.assign',
                'reports.view',
                'reports.view_shared',
                'reports.generate',
                'reports.export',
                'reports.share',
                'reports.manage_shares',
                'reports.delete_own',
                'guides.view_guidelines',
                'guides.view_user_guides',
            ],
        ],
        'director_it' => [
            'name'        => 'Director IT',
            'description' => 'Read-only Director IT view of completion, compliance, damage and reports.',
            'level'       => 30,
            'permissions' => [
                'blocks.view',
                'labs.view',
                'assignments.view',
                'checklists.view',
                'schedules.view',
                'inspections.view_own',
                'inspections.view_all',
                'damage.view_own',
                'damage.view_all',
                'reports.view',
                'reports.view_shared',
                'reports.delete_own',
                'guides.view_guidelines',
                'guides.view_user_guides',
            ],
        ],
        'vice_chancellor' => [
            'name'        => 'Vice Chancellor',
            'description' => 'Read-only Vice Chancellor view of completion, compliance, damage and reports.',
            'level'       => 35,
            'permissions' => [
                'blocks.view',
                'labs.view',
                'assignments.view',
                'checklists.view',
                'schedules.view',
                'inspections.view_own',
                'inspections.view_all',
                'damage.view_own',
                'damage.view_all',
                'reports.view',
                'reports.view_shared',
                'reports.delete_own',
                'guides.view_guidelines',
                'guides.view_user_guides',
            ],
        ],
        'system_administrator' => [
            'name'        => 'System Administrator',
            'description' => 'Administers accounts, roles, permissions, settings and the audit trail.',
            'level'       => 40,
            'permissions' => [
                'blocks.view',
                'blocks.manage',
                'labs.view',
                'labs.manage',
                'assignments.view',
                'assignments.manage',
                'assignments.split',
                'checklists.view',
                'checklists.manage',
                'schedules.view',
                'schedules.manage',
                'inspections.view_own',
                'inspections.view_all',
                'inspections.submit',
                'inspections.correct',
                'inspections.reinspect',
                'damage.view_own',
                'damage.view_all',
                'damage.manage',
                'damage.assign',
                'damage.report',
                'reports.view',
                'reports.view_shared',
                'reports.generate',
                'reports.export',
                'reports.share',
                'reports.manage_shares',
                'reports.delete_own',
                'reports.delete_any',
                'audit.view',
                'users.view',
                'users.manage',
                'roles.view',
                'roles.manage',
                'permissions.delegate',
                'system.config',
                'system.owner.manage',
                'guides.view_guidelines',
                'guides.view_user_guides',
                'settings.guides.manage',
            ],
        ],
        ];
    }

    public function run(): void
    {
        $roles = new RoleRepository();
        $permissions = new PermissionRepository();

        $permissionIds = [];

        foreach ($permissions->all() as $permission) {
            $permissionIds[(string) $permission['code']] = (int) $permission['id'];
        }

        foreach ($this->definitions() as $code => $definition) {
            $role = $roles->findByCode($code);

            if ($role === null) {
                $roleId = $roles->create([
                    'code'            => $code,
                    'name'            => $definition['name'],
                    'description'     => $definition['description'],
                    'is_system'       => 1,
                    'hierarchy_level' => $definition['level'],
                ]);
            } else {
                $roleId = (int) $role['id'];

                $roles->update($roleId, [
                    'name'            => $definition['name'],
                    'description'     => $definition['description'],
                    'hierarchy_level' => $definition['level'],
                ]);
            }

            foreach ($definition['permissions'] as $permissionCode) {
                $permissionId = $permissionIds[$permissionCode] ?? null;

                if ($permissionId === null) {
                    throw new RuntimeException('Permission "' . $permissionCode . '" is not registered - run the permission seeder first.');
                }

                $roles->setRolePermission($roleId, $permissionId, 'allow', null, 'Out-of-the-box role grant.');
            }
        }
    }
};
