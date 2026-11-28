<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

/**
 * Constraint-aware dependency checks for admin-managed records.
 *
 * Returns actionable reasons when deletion is blocked and lists prerequisite
 * steps so an administrator can regain full control safely.
 */
final class AdminDeletionService
{
    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forBlock(int $id): array
    {
        $block = Database::fetchOne('SELECT id, code, deleted_at FROM blocks WHERE id = :id', ['id' => $id]);
        if ($block === null) {
            return self::missing('block');
        }

        $counts = [
            'labs' => self::count('SELECT COUNT(*) FROM labs WHERE block_id = :id AND deleted_at IS NULL', ['id' => $id]),
            'archived_labs' => self::count('SELECT COUNT(*) FROM labs WHERE block_id = :id AND deleted_at IS NOT NULL', ['id' => $id]),
            'assignments' => self::count('SELECT COUNT(*) FROM user_assignments WHERE block_id = :id', ['id' => $id]),
            'requirements' => self::count('SELECT COUNT(*) FROM inspection_requirements WHERE block_id = :id', ['id' => $id]),
            'inspections' => self::count('SELECT COUNT(*) FROM inspections WHERE block_id = :id', ['id' => $id]),
            'damage_reports' => self::count('SELECT COUNT(*) FROM damage_reports WHERE block_id = :id', ['id' => $id]),
        ];

        $blockers = [];
        $prereqs = [];

        if ($counts['labs'] > 0 || $counts['archived_labs'] > 0) {
            $blockers[] = 'This block still contains lab records.';
            $prereqs[] = 'Delete or permanently remove all labs in this block first (including archived labs, if any). Review each lab\'s own dependencies before deleting it.';
        }
        if ($counts['assignments'] > 0) {
            $blockers[] = 'Block-level user assignments reference this block.';
            $prereqs[] = 'Delete or reassign the block assignments for this block first (Assignments → filter by block scope).';
        }
        if ($counts['requirements'] > 0) {
            $blockers[] = 'Inspection requirements/history reference this block.';
            $prereqs[] = 'Remove or resolve schedule periods/requirements that target this block\'s labs before deleting the block. If inspections have already been generated/submitted, keep the block archived for historical integrity.';
        }
        if ($counts['inspections'] > 0) {
            $blockers[] = 'Submitted or recorded inspections reference this block.';
            $prereqs[] = 'Inspection records are historical and cannot be detached. Keep this block archived instead of deleting it.';
        }
        if ($counts['damage_reports'] > 0) {
            $blockers[] = 'Damage reports reference this block.';
            $prereqs[] = 'Close/remove related damage records only if your policy allows it; otherwise keep the block archived to preserve maintenance history.';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable
            ? ['Deleting the block permanently removes it.']
            : [
                'Archive the block to hide it from active use while preserving records.',
                'Administrator "Force delete" can remove this block together with its labs, requirements, inspections/answers, and linked damage reports in one transaction (destructive).',
            ];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forLab(int $id): array
    {
        $lab = Database::fetchOne('SELECT id, code, deleted_at FROM labs WHERE id = :id', ['id' => $id]);
        if ($lab === null) {
            return self::missing('lab');
        }

        $counts = [
            'schedule_labs' => self::count('SELECT COUNT(*) FROM schedule_labs WHERE lab_id = :id', ['id' => $id]),
            'assignments' => self::count('SELECT COUNT(*) FROM user_assignments WHERE lab_id = :id', ['id' => $id]),
            'requirements' => self::count('SELECT COUNT(*) FROM inspection_requirements WHERE lab_id = :id', ['id' => $id]),
            'inspections' => self::count('SELECT COUNT(*) FROM inspections WHERE lab_id = :id', ['id' => $id]),
            'damage_reports' => self::count('SELECT COUNT(*) FROM damage_reports WHERE lab_id = :id', ['id' => $id]),
        ];

        $blockers = [];
        $prereqs = [];

        if ($counts['schedule_labs'] > 0) {
            $blockers[] = 'This lab is linked to one or more inspection schedules.';
            $prereqs[] = 'Remove the lab from all schedules first (Schedules → open schedule → Target Labs → Remove).';
        }
        if ($counts['assignments'] > 0) {
            $blockers[] = 'Lab-level user assignments reference this lab.';
            $prereqs[] = 'Delete or end the lab assignments for this lab first (Assignments).';
        }
        if ($counts['requirements'] > 0) {
            $blockers[] = 'Inspection requirements reference this lab.';
            $prereqs[] = 'Requirements are generated from schedules/periods. You must remove dependent schedule periods/requirements that reference this lab first; if inspections exist, keep the lab archived for history.';
        }
        if ($counts['inspections'] > 0) {
            $blockers[] = 'Inspection records reference this lab.';
            $prereqs[] = 'Submitted inspections are historical records and cannot be removed from this screen. Archive the lab instead to preserve integrity.';
        }
        if ($counts['damage_reports'] > 0) {
            $blockers[] = 'Damage reports reference this lab.';
            $prereqs[] = 'Damage history is tied to the lab. Archive the lab instead of deleting it.';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable
            ? ['Deleting the lab permanently removes it.']
            : [
                'Archive the lab to remove it from active scheduling/assignment while keeping history.',
                'Administrator "Force delete" can remove this lab together with its schedule links, requirements, inspections/answers, and linked damage reports in one transaction (destructive).',
            ];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forAssignment(int $id): array
    {
        $row = Database::fetchOne('SELECT id FROM user_assignments WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            return self::missing('assignment');
        }

        // user_assignments has no inbound foreign-key references in the schema.
        return [
            'deletable' => true,
            'action' => 'delete',
            'blockers' => [],
            'prerequisites' => [],
            'alternatives' => ['Deactivate the assignment instead if you want to keep it for historical reference.'],
            'counts' => [],
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forSchedule(int $id): array
    {
        $row = Database::fetchOne('SELECT id, name FROM inspection_schedules WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            return self::missing('schedule');
        }

        $counts = [
            'slots' => self::count('SELECT COUNT(*) FROM schedule_slots WHERE schedule_id = :id', ['id' => $id]),
            'schedule_labs' => self::count('SELECT COUNT(*) FROM schedule_labs WHERE schedule_id = :id', ['id' => $id]),
            'periods' => self::count('SELECT COUNT(*) FROM inspection_periods WHERE schedule_id = :id', ['id' => $id]),
            'inspections' => self::count('SELECT COUNT(*) FROM inspections WHERE schedule_id = :id', ['id' => $id]),
            'requirements' => self::count('SELECT COUNT(*) FROM inspection_requirements r JOIN inspection_periods p ON p.id = r.period_id WHERE p.schedule_id = :id', ['id' => $id]),
            'damage_reports' => self::count('SELECT COUNT(*) FROM damage_reports dr JOIN inspections i ON i.id = dr.inspection_id WHERE i.schedule_id = :id', ['id' => $id]),
        ];

        $blockers = [];
        $prereqs = [];

        if ($counts['periods'] > 0) {
            $blockers[] = 'Generated inspection periods exist for this schedule.';
            $prereqs[] = 'Normal delete is blocked while periods/requirements/inspections exist. Use "Force delete" as administrator to remove dependent periods, requirements, inspections/answers, and linked damage reports in one action (destructive), or deactivate/end the schedule to preserve history.';
        }
        if ($counts['inspections'] > 0) {
            $blockers[] = 'Inspection records reference this schedule.';
            $prereqs[] = 'Submitted/recorded inspections prevent normal deletion. "Force delete" can remove them and their dependents if you explicitly confirm as administrator.';
        }
        if ($counts['requirements'] > 0 && $counts['periods'] === 0) {
            $blockers[] = 'Inspection requirements still reference this schedule\'s periods.';
            $prereqs[] = 'Remove remaining requirements/period data linked to this schedule before deleting it, or use "Force delete".';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable
            ? ['Deleting the schedule will also remove its slots and lab links.']
            : ['Set the schedule to inactive and/or set Active To in the past to stop future generation while preserving history.', 'Administrator "Force delete" can remove this schedule and all dependent generated data first.'];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forScheduleSlot(int $slotId): array
    {
        $row = Database::fetchOne('SELECT id, schedule_id FROM schedule_slots WHERE id = :id', ['id' => $slotId]);
        if ($row === null) {
            return self::missing('schedule slot');
        }

        $counts = [
            'periods' => self::count('SELECT COUNT(*) FROM inspection_periods WHERE slot_id = :id', ['id' => $slotId]),
            'requirements' => self::count('SELECT COUNT(*) FROM inspection_requirements r JOIN inspection_periods p ON p.id = r.period_id WHERE p.slot_id = :id', ['id' => $slotId]),
            'inspections' => self::count('SELECT COUNT(*) FROM inspections WHERE slot_id = :id', ['id' => $slotId]),
            'damage_reports' => self::count('SELECT COUNT(*) FROM damage_reports dr JOIN inspections i ON i.id = dr.inspection_id WHERE i.slot_id = :id', ['id' => $slotId]),
        ];

        $blockers = [];
        $prereqs = [];
        if ($counts['periods'] > 0) {
            $blockers[] = 'Inspection periods were generated for this slot.';
            $prereqs[] = 'Normal delete is blocked while generated periods/requirements exist. Use "Force delete" as administrator to remove dependent periods, requirements, inspections/answers, and linked damage reports for this slot (destructive), or deactivate the slot to preserve history.';
        }
        if ($counts['inspections'] > 0) {
            $blockers[] = 'Inspection records reference this slot.';
            $prereqs[] = 'Historical inspections prevent normal deletion. "Force delete" can remove them and their dependents if you explicitly confirm as administrator.';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable ? [] : [
            'Deactivate this slot to exclude it from future period generation (recommended).',
            'Administrator "Force delete" can remove this slot and all dependent generated data first.',
        ];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forPeriod(int $periodId): array
    {
        $row = Database::fetchOne('SELECT id, period_label, schedule_id, slot_id FROM inspection_periods WHERE id = :id', ['id' => $periodId]);
        if ($row === null) {
            return self::missing('inspection period');
        }

        $counts = [
            'requirements' => self::count('SELECT COUNT(*) FROM inspection_requirements WHERE period_id = :id', ['id' => $periodId]),
            'inspections' => self::count('SELECT COUNT(*) FROM inspections WHERE period_id = :id', ['id' => $periodId]),
            'damage_reports' => self::count('SELECT COUNT(*) FROM damage_reports dr JOIN inspections i ON i.id = dr.inspection_id WHERE i.period_id = :id', ['id' => $periodId]),
        ];

        $blockers = [];
        $prereqs = [];
        if ($counts['inspections'] > 0) {
            $blockers[] = 'Submitted/recorded inspections reference this period.';
            $prereqs[] = 'Normal delete is blocked while inspections exist. An administrator can use "Force delete" to remove this period together with its requirements, inspections/answers, and linked damage reports (destructive).';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable
            ? ['Deleting the period also removes its generated requirements.']
            : ['Keep the period for history, or use the administrator "Force delete" action if this data is disposable.'];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forScheduleLab(int $scheduleLabId): array
    {
        $row = Database::fetchOne('SELECT id FROM schedule_labs WHERE id = :id', ['id' => $scheduleLabId]);
        if ($row === null) {
            return self::missing('schedule lab link');
        }

        // schedule_labs has no inbound foreign-key references.
        return [
            'deletable' => true,
            'action' => 'delete',
            'blockers' => [],
            'prerequisites' => ['Removing the lab from the schedule stops future requirement generation for it in this schedule. Existing generated periods/requirements for that lab remain until handled separately.'],
            'alternatives' => [],
            'counts' => [],
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forRole(int $id): array
    {
        $role = Database::fetchOne('SELECT id, code, is_system FROM roles WHERE id = :id', ['id' => $id]);
        if ($role === null) {
            return self::missing('role');
        }

        $counts = [
            'users' => self::count('SELECT COUNT(*) FROM user_roles WHERE role_id = :id', ['id' => $id]),
            'permission_links' => self::count('SELECT COUNT(*) FROM role_permissions WHERE role_id = :id', ['id' => $id]),
        ];

        $blockers = [];
        $prereqs = [];

        if ((int) ($role['is_system'] ?? 0) === 1) {
            $blockers[] = 'This is a system role.';
            $prereqs[] = 'System roles are protected. Rename/adjust permissions if needed, but do not delete core roles required by the application.';
        }
        if ($counts['users'] > 0) {
            $blockers[] = 'User accounts are currently assigned this role.';
            $prereqs[] = 'Remove this role from all assigned users first (Users → open each account → Roles), then delete the role.';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable ? [] : ['Keep the role and adjust its permissions or remove it from users instead of deleting it.'];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forUser(int $id, ?int $actorId = null): array
    {
        $user = Database::fetchOne('SELECT id, email, is_system_owner, status, deleted_at FROM users WHERE id = :id', ['id' => $id]);
        if ($user === null) {
            return self::missing('user');
        }

        $counts = [
            'inspections_as_inspector' => self::count('SELECT COUNT(*) FROM inspections WHERE inspector_id = :id', ['id' => $id]),
            'inspection_answers' => self::count('SELECT COUNT(*) FROM inspection_answers WHERE answered_by = :id', ['id' => $id]),
            'damage_reported' => self::count('SELECT COUNT(*) FROM damage_reports WHERE reported_by = :id', ['id' => $id]),
            'damage_history' => self::count('SELECT COUNT(*) FROM damage_status_history WHERE changed_by = :id', ['id' => $id]),
            'damage_comments' => self::count('SELECT COUNT(*) FROM damage_comments WHERE author_id = :id', ['id' => $id]),
            'report_generations' => self::count('SELECT COUNT(*) FROM report_generations WHERE generated_by = :id', ['id' => $id]),
            'report_shares_created' => self::count('SELECT COUNT(*) FROM report_shares WHERE created_by = :id', ['id' => $id]),
            'audit_logs' => self::count('SELECT COUNT(*) FROM audit_logs WHERE actor_id = :id', ['id' => $id]),
            'user_roles' => self::count('SELECT COUNT(*) FROM user_roles WHERE user_id = :id', ['id' => $id]),
            'assignments' => self::count('SELECT COUNT(*) FROM user_assignments WHERE user_id = :id', ['id' => $id]),
        ];

        $blockers = [];
        $prereqs = [];

        if ($actorId !== null && $actorId === $id) {
            $blockers[] = 'You cannot delete your own account while signed in.';
            $prereqs[] = 'Sign in with another administrator account to remove or archive this account.';
        }
        if ((int) ($user['is_system_owner'] ?? 0) === 1) {
            $blockers[] = 'This account is a system owner.';
            $prereqs[] = 'Transfer/remove system ownership to another eligible account first (and ensure another active system owner remains) before deleting or archiving this account.';
        }

        // Report generations/shares are soft-deleted and detached when a user
        // is force-deleted; they no longer block the operation.
        $restrictRefs = $counts['inspections_as_inspector'] + $counts['inspection_answers'] + $counts['damage_reported'] + $counts['damage_history'] + $counts['damage_comments'];
        if ($restrictRefs > 0) {
            $blockers[] = 'This user is referenced by historical inspection or damage records that cannot be detached safely.';
            $prereqs[] = 'Hard deletion is not possible while these records exist (inspections/answers submitted by the user, damage reports/history/comments authored by the user). Preserve accountability by deactivating or archiving the account instead.';
        }

        $deletable = $blockers === [];
        $alternatives = [];
        if (!$deletable) {
            $alternatives[] = 'Set status to Suspended or Inactive to block access immediately.';
            $alternatives[] = 'Archive (soft-delete) the account to remove it from active lists while keeping historical references intact, if permitted.';
            $alternatives[] = 'Reassign or remove user assignments/roles as needed before archiving.';
        }

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forChecklistTemplate(int $id): array
    {
        $row = Database::fetchOne('SELECT id, status, code, version FROM checklist_templates WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            return self::missing('checklist template');
        }

        $counts = [
            'schedules' => self::count('SELECT COUNT(*) FROM inspection_schedules WHERE template_id = :id', ['id' => $id]),
            'inspections' => self::count('SELECT COUNT(*) FROM inspections WHERE template_id = :id', ['id' => $id]),
            'items' => self::count('SELECT COUNT(*) FROM checklist_items WHERE template_id = :id', ['id' => $id]),
            'groups' => self::count('SELECT COUNT(*) FROM checklist_item_groups WHERE template_id = :id', ['id' => $id]),
        ];

        $blockers = [];
        $prereqs = [];
        $status = (string) ($row['status'] ?? '');

        if ($status === 'active') {
            $blockers[] = 'Active checklist templates cannot be deleted while they are the active version.';
            $prereqs[] = 'Activate another template version or retire this one first. If it is referenced by schedules/inspections, keep or retire it for historical integrity instead of deleting.';
        }
        if ($counts['schedules'] > 0) {
            $blockers[] = 'Inspection schedules reference this template.';
            $prereqs[] = 'Remove or reconfigure schedules using this template first (only possible if those schedules have no dependent periods/inspections).';
        }
        if ($counts['inspections'] > 0) {
            $blockers[] = 'Inspection records reference this template.';
            $prereqs[] = 'Historical inspections prevent deletion. Keep/retire the template instead.';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable
            ? ['Deleting this template permanently removes its groups and items.']
            : ['Retire/keep the template for history, or clone to a new draft for changes.'];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forChecklistItem(int $itemId): array
    {
        $row = Database::fetchOne('SELECT i.id, i.template_id, t.status AS template_status, i.code FROM checklist_items i JOIN checklist_templates t ON t.id = i.template_id WHERE i.id = :id', ['id' => $itemId]);
        if ($row === null) {
            return self::missing('checklist item');
        }

        $counts = [
            'answers' => self::count('SELECT COUNT(*) FROM inspection_answers WHERE checklist_item_id = :id', ['id' => $itemId]),
            'damage_reports' => self::count('SELECT COUNT(*) FROM damage_reports WHERE checklist_item_id = :id', ['id' => $itemId]),
        ];

        $blockers = [];
        $prereqs = [];

        if (($row['template_status'] ?? '') !== 'draft') {
            $blockers[] = 'Items can only be deleted from a draft template.';
            $prereqs[] = 'Clone the template to a new draft version to change its items while preserving historical wording.';
        }
        if ($counts['answers'] > 0) {
            $blockers[] = 'Inspection answers reference this checklist item.';
            $prereqs[] = 'Items answered in inspections cannot be deleted. Keep the item or create a new template version instead.';
        }
        // damage_reports.checklist_item_id is SET NULL so it does not block, but mentionable.

        $deletable = $blockers === [];
        $alternatives = $deletable ? [] : ['Deactivate the item or clone the template to a new draft version.'];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    public static function forChecklistGroup(int $groupId): array
    {
        $row = Database::fetchOne('SELECT g.id, g.template_id, t.status AS template_status FROM checklist_item_groups g JOIN checklist_templates t ON t.id = g.template_id WHERE g.id = :id', ['id' => $groupId]);
        if ($row === null) {
            return self::missing('checklist group');
        }

        $counts = [
            'items' => self::count('SELECT COUNT(*) FROM checklist_items WHERE group_id = :id', ['id' => $groupId]),
        ];

        $blockers = [];
        $prereqs = [];
        if (($row['template_status'] ?? '') !== 'draft') {
            $blockers[] = 'Groups can only be changed/deleted on a draft template.';
            $prereqs[] = 'Clone the template to a new draft version to modify groups.';
        }

        $deletable = $blockers === [];
        $alternatives = $deletable
            ? ['Deleting a group makes its items ungrouped (items are not deleted).']
            : ['Clone the template to a new draft version.'];

        return [
            'deletable' => $deletable,
            'action' => $deletable ? 'delete' : 'blocked',
            'blockers' => $blockers,
            'prerequisites' => $prereqs,
            'alternatives' => $alternatives,
            'counts' => $counts,
        ];
    }

    public static function formatExplanation(array $check): string
    {
        $parts = [];
        if (!empty($check['blockers'])) {
            $parts[] = 'Cannot delete: ' . implode(' ', $check['blockers']);
        }
        if (!empty($check['prerequisites'])) {
            $parts[] = 'To delete this, first: ' . implode(' ', $check['prerequisites']);
        }
        if (!empty($check['alternatives'])) {
            $parts[] = 'Alternatives: ' . implode(' ', $check['alternatives']);
        }
        return trim(implode(' ', $parts));
    }

    /**
     * @param array<string,int|string> $params
     */
    private static function count(string $sql, array $params): int
    {
        return (int) Database::fetchValue($sql, $params);
    }

    /**
     * @return array{deletable:bool,action:string,blockers:array<int,string>,prerequisites:array<int,string>,alternatives:array<int,string>,counts:array<string,int>}
     */
    private static function missing(string $entity): array
    {
        return [
            'deletable' => false,
            'action' => 'missing',
            'blockers' => ['The ' . $entity . ' record was not found.'],
            'prerequisites' => [],
            'alternatives' => [],
            'counts' => [],
        ];
    }
}
