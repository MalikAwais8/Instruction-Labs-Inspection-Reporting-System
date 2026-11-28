<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

/**
 * Administrator-only destructive deletion.
 *
 * Removes a requested record and every dependent record that would otherwise
 * block deletion. All work runs in one transaction: if any step fails, the
 * whole operation is rolled back.
 *
 * Intended for explicit, confirmed administrator actions (e.g. clearing
 * disposable test data). Prefer the normal constraint-aware delete or
 * deactivate/archive actions when history must be preserved.
 */
final class AdminForceDeleteService
{
    /**
     * Force-delete a schedule and everything generated from it.
     *
     * @return array<string,int>
     */
    public static function schedule(int $scheduleId): array
    {
        return Database::transaction(function () use ($scheduleId): array {
            $counts = [];
            $counts['damage_reports'] = self::deleteDamageReports(
                'INNER JOIN inspections i ON i.id = dr.inspection_id WHERE i.schedule_id = :id',
                ['id' => $scheduleId]
            );
            $counts['inspections'] = Database::execute('DELETE FROM inspections WHERE schedule_id = :id', ['id' => $scheduleId]);
            // Deleting periods cascades to inspection_requirements.
            $counts['periods'] = Database::execute('DELETE FROM inspection_periods WHERE schedule_id = :id', ['id' => $scheduleId]);
            $counts['schedule_labs'] = Database::execute('DELETE FROM schedule_labs WHERE schedule_id = :id', ['id' => $scheduleId]);
            $counts['slots'] = Database::execute('DELETE FROM schedule_slots WHERE schedule_id = :id', ['id' => $scheduleId]);
            $counts['schedule'] = Database::execute('DELETE FROM inspection_schedules WHERE id = :id', ['id' => $scheduleId]);

            return $counts;
        });
    }

    /**
     * Force-delete a schedule slot and everything generated for it.
     *
     * @return array<string,int>
     */
    public static function scheduleSlot(int $slotId): array
    {
        return Database::transaction(function () use ($slotId): array {
            $counts = [];
            $counts['damage_reports'] = self::deleteDamageReports(
                'INNER JOIN inspections i ON i.id = dr.inspection_id WHERE i.slot_id = :id',
                ['id' => $slotId]
            );
            $counts['inspections'] = Database::execute('DELETE FROM inspections WHERE slot_id = :id', ['id' => $slotId]);
            // Deleting periods cascades to inspection_requirements.
            $counts['periods'] = Database::execute('DELETE FROM inspection_periods WHERE slot_id = :id', ['id' => $slotId]);
            $counts['slot'] = Database::execute('DELETE FROM schedule_slots WHERE id = :id', ['id' => $slotId]);

            return $counts;
        });
    }

    /**
     * Force-delete an inspection period and everything generated from it.
     *
     * @return array<string,int>
     */
    public static function period(int $periodId): array
    {
        return Database::transaction(function () use ($periodId): array {
            $counts = [];
            $counts['damage_reports'] = self::deleteDamageReports(
                'INNER JOIN inspections i ON i.id = dr.inspection_id WHERE i.period_id = :id',
                ['id' => $periodId]
            );
            $counts['inspections'] = Database::execute('DELETE FROM inspections WHERE period_id = :id', ['id' => $periodId]);
            // Deleting the period cascades to inspection_requirements.
            $counts['period'] = Database::execute('DELETE FROM inspection_periods WHERE id = :id', ['id' => $periodId]);

            return $counts;
        });
    }

    /**
     * Force-delete a block together with its labs and all dependent data.
     *
     * @return array<string,int>
     */
    public static function block(int $blockId): array
    {
        return Database::transaction(function () use ($blockId): array {
            $params = ['id' => $blockId];
            $counts = [];

            // Damage reports may reference the block, a lab in the block, or an
            // inspection belonging to either. Remove all of them first.
            $counts['damage_reports'] = Database::execute(
                'DELETE dr FROM damage_reports dr
                 LEFT JOIN inspections i ON i.id = dr.inspection_id
                 LEFT JOIN labs l ON l.id = dr.lab_id
                 WHERE dr.block_id = :id
                    OR l.block_id = :lab_block
                    OR i.block_id = :inspection_block
                    OR i.lab_id IN (SELECT id FROM labs WHERE block_id = :sub_block)',
                $params + [
                    'lab_block' => $blockId,
                    'inspection_block' => $blockId,
                    'sub_block' => $blockId,
                ]
            );
            // inspection_answers cascade; self-references are SET NULL.
            $counts['inspections'] = Database::execute(
                'DELETE i FROM inspections i
                 LEFT JOIN labs l ON l.id = i.lab_id
                 WHERE i.block_id = :id OR l.block_id = :lab_block',
                $params + ['lab_block' => $blockId]
            );
            $counts['requirements'] = Database::execute(
                'DELETE r FROM inspection_requirements r
                 LEFT JOIN labs l ON l.id = r.lab_id
                 WHERE r.block_id = :id OR l.block_id = :lab_block',
                $params + ['lab_block' => $blockId]
            );
            $counts['schedule_labs'] = Database::execute(
                'DELETE sl FROM schedule_labs sl
                 INNER JOIN labs l ON l.id = sl.lab_id
                 WHERE l.block_id = :id',
                $params
            );
            // user_assignments cascade.
            $counts['labs'] = Database::execute('DELETE FROM labs WHERE block_id = :id', $params);
            $counts['block'] = Database::execute('DELETE FROM blocks WHERE id = :id', $params);

            return $counts;
        });
    }

    /**
     * Force-delete a lab together with all dependent data.
     *
     * @return array<string,int>
     */
    public static function lab(int $labId): array
    {
        return Database::transaction(function () use ($labId): array {
            $params = ['id' => $labId];
            $counts = [];

            $counts['damage_reports'] = Database::execute(
                'DELETE dr FROM damage_reports dr
                 LEFT JOIN inspections i ON i.id = dr.inspection_id
                 WHERE dr.lab_id = :id OR i.lab_id = :inspection_lab',
                $params + ['inspection_lab' => $labId]
            );
            // inspection_answers cascade; self-references are SET NULL.
            $counts['inspections'] = Database::execute('DELETE FROM inspections WHERE lab_id = :id', $params);
            $counts['requirements'] = Database::execute('DELETE FROM inspection_requirements WHERE lab_id = :id', $params);
            $counts['schedule_labs'] = Database::execute('DELETE FROM schedule_labs WHERE lab_id = :id', $params);
            // user_assignments cascade.
            $counts['lab'] = Database::execute('DELETE FROM labs WHERE id = :id', $params);

            return $counts;
        });
    }

    /**
     * Force-delete a non-system role and detach it from all users.
     *
     * @return array<string,int>
     */
    public static function role(int $roleId): array
    {
        return Database::transaction(function () use ($roleId): array {
            $counts = [];
            $counts['user_roles'] = Database::execute('DELETE FROM user_roles WHERE role_id = :id', ['id' => $roleId]);
            // role_permissions cascade.
            $counts['role'] = Database::execute('DELETE FROM roles WHERE id = :id', ['id' => $roleId]);

            return $counts;
        });
    }

    /**
     * Force-delete a checklist template together with its groups/items and all
     * inspections/schedules that depend on it.
     *
     * @return array<string,int>
     */
    public static function checklistTemplate(int $templateId): array
    {
        return Database::transaction(function () use ($templateId): array {
            $params = ['id' => $templateId];
            $counts = [];

            // Reports attached to affected inspections must go before inspections.
            $counts['damage_reports'] = Database::execute(
                'DELETE dr FROM damage_reports dr
                 LEFT JOIN inspections i ON i.id = dr.inspection_id
                 LEFT JOIN inspection_schedules s ON s.id = i.schedule_id
                 WHERE i.template_id = :id OR s.template_id = :schedule_template',
                $params + ['schedule_template' => $templateId]
            );
            // inspection_answers cascade; requirement links are SET NULL.
            $counts['inspections'] = Database::execute(
                'DELETE i FROM inspections i
                 LEFT JOIN inspection_schedules s ON s.id = i.schedule_id
                 WHERE i.template_id = :id OR s.template_id = :schedule_template',
                $params + ['schedule_template' => $templateId]
            );
            // Deleting periods cascades to inspection_requirements.
            $counts['periods'] = Database::execute(
                'DELETE p FROM inspection_periods p
                 INNER JOIN inspection_schedules s ON s.id = p.schedule_id
                 WHERE s.template_id = :id',
                $params
            );
            $counts['schedule_labs'] = Database::execute(
                'DELETE sl FROM schedule_labs sl
                 INNER JOIN inspection_schedules s ON s.id = sl.schedule_id
                 WHERE s.template_id = :id',
                $params
            );
            $counts['slots'] = Database::execute(
                'DELETE sl FROM schedule_slots sl
                 INNER JOIN inspection_schedules s ON s.id = sl.schedule_id
                 WHERE s.template_id = :id',
                $params
            );
            $counts['schedules'] = Database::execute('DELETE FROM inspection_schedules WHERE template_id = :id', $params);
            // checklist_items / checklist_item_groups cascade.
            $counts['template'] = Database::execute('DELETE FROM checklist_templates WHERE id = :id', $params);

            return $counts;
        });
    }

    /**
     * Force-delete a checklist item and the answers that reference it.
     *
     * @return array<string,int>
     */
    public static function checklistItem(int $itemId): array
    {
        return Database::transaction(function () use ($itemId): array {
            $params = ['id' => $itemId];
            $counts = [];
            $counts['answers'] = Database::execute('DELETE FROM inspection_answers WHERE checklist_item_id = :id', $params);
            // damage_reports.checklist_item_id is SET NULL.
            $counts['item'] = Database::execute('DELETE FROM checklist_items WHERE id = :id', $params);

            return $counts;
        });
    }

    /**
     * Force-delete a checklist group (its items become ungrouped).
     *
     * @return array<string,int>
     */
    public static function checklistGroup(int $groupId): array
    {
        return Database::transaction(function () use ($groupId): array {
            $params = ['id' => $groupId];
            $counts = [];
            $counts['group'] = Database::execute('DELETE FROM checklist_item_groups WHERE id = :id', $params);

            return $counts;
        });
    }

    /**
     * Force-delete a user account and the historical records that reference it.
     *
     * The controller must still guard against deleting yourself, a system
     * owner, or the last active permission administrator.
     *
     * @return array<string,int>
     */
    public static function user(int $userId): array
    {
        return Database::transaction(function () use ($userId): array {
            $params = ['id' => $userId];
            $counts = [];

            // Remove reports authored by the user, and reports attached to the
            // user's own inspections, before those inspections can be deleted.
            $counts['damage_reports'] = Database::execute(
                'DELETE dr FROM damage_reports dr
                 LEFT JOIN inspections i ON i.id = dr.inspection_id
                 WHERE dr.reported_by = :id OR i.inspector_id = :inspector',
                $params + ['inspector' => $userId]
            );
            // inspection_answers cascade; self-references and requirement links
            // are SET NULL.
            $counts['inspections'] = Database::execute('DELETE FROM inspections WHERE inspector_id = :id', $params);
            // Answers given by the user on other inspectors' records.
            $counts['inspection_answers'] = Database::execute('DELETE FROM inspection_answers WHERE answered_by = :id', $params);
            $counts['damage_history'] = Database::execute('DELETE FROM damage_status_history WHERE changed_by = :id', $params);
            $counts['damage_comments'] = Database::execute('DELETE FROM damage_comments WHERE author_id = :id', $params);
            // Report history is preserved. Hide it so deleted users' shares are
            // not visible, while the foreign key detaches cleanly (SET NULL).
            $counts['report_generations'] = Database::execute(
                'UPDATE report_generations
                 SET deleted_at = NOW(6), delete_reason = :reason
                 WHERE generated_by = :id AND deleted_at IS NULL',
                $params + ['reason' => 'Creator account removed']
            );
            $counts['report_shares'] = Database::execute(
                'UPDATE report_shares
                 SET deleted_at = NOW(6), delete_reason = :reason,
                     revoked_at = COALESCE(revoked_at, NOW(6)),
                     revoke_reason = COALESCE(revoke_reason, :reason)
                 WHERE created_by = :id AND deleted_at IS NULL',
                $params + ['reason' => 'Creator account removed']
            );
            // roles/permissions/assignments/notifications cascade; audit actors
            // are detached (SET NULL).
            $counts['user'] = Database::execute('DELETE FROM users WHERE id = :id', $params);

            return $counts;
        });
    }

    /**
     * Delete damage reports (their history/comments cascade) that are linked
     * to the inspections matched by $joinAndWhere.
     *
     * @param array<string,int|string> $params
     */
    private static function deleteDamageReports(string $joinAndWhere, array $params): int
    {
        return Database::execute(
            'DELETE dr FROM damage_reports dr ' . $joinAndWhere,
            $params
        );
    }
}
