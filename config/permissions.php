<?php

declare(strict_types=1);

/**
 * PERMISSION REGISTRY — the single source of truth.
 *
 * The admin UI, the seeder and PermissionService all read this file.
 *
 * Keys:
 *   name        Human label shown in the interface.
 *   group       Grouping used by the delegation screen.
 *   description What the permission allows.
 *   delegable   May be granted to another account by a permission administrator.
 *   owner_only  May only be granted by the system owner.
 *   system      System-level (administration/governance) rather than operational.
 */

return [
    // ------------------------------------------------------------ structure
    'blocks.view' => [
        'name' => 'View blocks', 'group' => 'structure', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See the list of university blocks.',
    ],
    'blocks.manage' => [
        'name' => 'Manage blocks', 'group' => 'structure', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Create, edit and archive blocks.',
    ],
    'labs.view' => [
        'name' => 'View labs', 'group' => 'structure', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See the list of labs.',
    ],
    'labs.manage' => [
        'name' => 'Manage labs', 'group' => 'structure', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Create, edit and archive labs.',
    ],
    'assignments.view' => [
        'name' => 'View assignments', 'group' => 'structure', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See which executives are assigned to which blocks and labs.',
    ],
    'assignments.manage' => [
        'name' => 'Manage assignments', 'group' => 'structure', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Assign and unassign executives to blocks and labs.',
    ],
    'assignments.split' => [
        'name' => 'Split large labs', 'group' => 'structure', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Share one quick-mode lab above the PC threshold between several executives, one consecutive PC range each. Delegated by a system administrator.',
    ],

    // ------------------------------------------------------------ checklist
    'checklists.view' => [
        'name' => 'View checklists', 'group' => 'checklist', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See checklist templates, versions and items.',
    ],
    'checklists.manage' => [
        'name' => 'Manage checklists', 'group' => 'checklist', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Create template versions, add, edit, reorder, activate and deactivate items.',
    ],

    // ------------------------------------------------------------- schedule
    'schedules.view' => [
        'name' => 'View schedules', 'group' => 'schedule', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See inspection schedules, periods and target labs.',
    ],
    'schedules.manage' => [
        'name' => 'Manage schedules', 'group' => 'schedule', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Configure inspection days, periods, due dates, target labs and responsible executives.',
    ],

    // ----------------------------------------------------------- inspections
    'inspections.view_own' => [
        'name' => 'View own inspections', 'group' => 'inspections', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See inspections personally submitted, and damage raised in them.',
    ],
    'inspections.view_all' => [
        'name' => 'View all inspections', 'group' => 'inspections', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See every inspection record in the register.',
    ],
    'inspections.submit' => [
        'name' => 'Submit inspections', 'group' => 'inspections', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Start and submit inspections for assigned labs.',
    ],
    'inspections.correct' => [
        'name' => 'Correct inspections', 'group' => 'inspections', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Record an auditable correction or void against a submitted inspection.',
    ],
    'inspections.reinspect' => [
        'name' => 'Request reinspection', 'group' => 'inspections', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Request an authorised reinspection of a completed inspection.',
    ],

    // --------------------------------------------------------------- damage
    'damage.view_own' => [
        'name' => 'View own damage reports', 'group' => 'damage', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See damage issues linked to personally submitted inspections.',
    ],
    'damage.view_all' => [
        'name' => 'View all damage reports', 'group' => 'damage', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See every damage and maintenance issue.',
    ],
    'damage.manage' => [
        'name' => 'Manage damage issues', 'group' => 'damage', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Update status, add resolution notes, resolve and close issues.',
    ],
    'damage.assign' => [
        'name' => 'Assign damage issues', 'group' => 'damage', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Assign a responsible person to a damage issue.',
    ],

    // -------------------------------------------------------------- reports
    'reports.view' => [
        'name' => 'View reports', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Open the report centre and review report/share history available to the signed-in user.',
    ],
    'reports.view_shared' => [
        'name' => 'View shared reports', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Open report records that another authorised user shared with the signed-in user.',
    ],
    'reports.generate' => [
        'name' => 'Generate reports', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Build report previews and summary statistics.',
    ],
    'reports.export' => [
        'name' => 'Export reports', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Download reports as PDF or CSV.',
    ],
    'reports.share' => [
        'name' => 'Share reports', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Create a report sharing record for authorised recipients.',
    ],
    'reports.manage_shares' => [
        'name' => 'Manage shared reports', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Review and revoke report sharing records created by any user.',
    ],
    'reports.delete_own' => [
        'name' => 'Delete own report history', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Soft-delete the signed-in user\'s own generated reports and report shares, immediately hiding linked shares.',
    ],
    'reports.delete_any' => [
        'name' => 'Delete any report history', 'group' => 'reports', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Soft-delete any generated report or report share, including records created by other users.',
    ],

    // ---------------------------------------------------------------- guides
    'guides.view_guidelines' => [
        'name' => 'View guidelines', 'group' => 'guides', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Open the consolidated Guidelines reference when Guidelines visibility is enabled.',
    ],
    'guides.view_user_guides' => [
        'name' => 'View user guides', 'group' => 'guides', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Open the role-specific user guides when guide visibility is enabled.',
    ],

    // ----------------------------------------------------------- governance
    'audit.view' => [
        'name' => 'View audit trail', 'group' => 'governance', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'Read the protected audit trail. Only system administrators may purge old entries.',
    ],
    'audit.purge' => [
        'name' => 'Purge audit trail', 'group' => 'governance', 'delegable' => false, 'owner_only' => true, 'system' => true,
        'description' => 'Delete audit entries (not exposed in the interface in v1).',
    ],

    // -------------------------------------------------------- administration
    'users.view' => [
        'name' => 'View users', 'group' => 'administration', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'See user accounts, their roles and their effective permissions.',
    ],
    'users.manage' => [
        'name' => 'Manage users', 'group' => 'administration', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'Create, edit, suspend and deactivate user accounts.',
    ],
    'roles.view' => [
        'name' => 'View roles', 'group' => 'administration', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'See roles and the permissions attached to them.',
    ],
    'roles.manage' => [
        'name' => 'Manage roles', 'group' => 'administration', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'Create roles and change the permission set of a role.',
    ],
    'permissions.delegate' => [
        'name' => 'Delegate permissions', 'group' => 'administration', 'delegable' => true, 'owner_only' => true, 'system' => true,
        'description' => 'Grant or revoke individual permissions for other accounts. Only the system owner may confer this permission.',
    ],
    'system.config' => [
        'name' => 'System configuration', 'group' => 'administration', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'Edit system settings, branding and policy switches.',
    ],
    'settings.guides.manage' => [
        'name' => 'Manage guide visibility', 'group' => 'administration', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'Change which users may view Guidelines and the role-specific user guides.',
    ],
    'system.owner.manage' => [
        'name' => 'Manage system owners', 'group' => 'administration', 'delegable' => false, 'owner_only' => true, 'system' => true,
        'description' => 'Designate or remove a system owner. Available to the system owner only.',
    ],

    // ------------------------------------------- newly delegable capabilities
    'schedules.generate' => [
        'name' => 'Generate inspection requirements', 'group' => 'schedule', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Generate periods and requirements from a schedule using its saved generation window.',
    ],
    'inspection_periods.view' => [
        'name' => 'View inspection periods', 'group' => 'schedule', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'See generated inspection periods with their requirement, inspection and damage counts.',
    ],
    'inspection_periods.manage' => [
        'name' => 'Manage inspection periods', 'group' => 'schedule', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Delete generated inspection periods when no inspection history blocks normal deletion.',
    ],
    'system.force_delete' => [
        'name' => 'Force delete records', 'group' => 'administration', 'delegable' => true, 'owner_only' => false, 'system' => true,
        'description' => 'Use administrator force delete on schedules, periods, slots, structure, checklists, roles and users. Destructive and audited.',
    ],

    // ------------------------------------------------------ damage reporting
    'damage.report' => [
        'name' => 'Report damage', 'group' => 'damage', 'delegable' => true, 'owner_only' => false, 'system' => false,
        'description' => 'Create a damage or maintenance report for an Instruction Lab.',
    ],
];
