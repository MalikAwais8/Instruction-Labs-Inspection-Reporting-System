<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

final class InspectionRepository
{
    public function findRequirement(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT r.*, p.opens_at, p.due_at, p.closes_at, p.period_label,
                    CASE WHEN p.opens_at <= UTC_TIMESTAMP() AND p.closes_at > UTC_TIMESTAMP() THEN 1 ELSE 0 END AS can_start,
                    s.slot_no, s.label AS slot_label,
                    l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    l.inspection_mode, l.quick_pc_count, l.quick_pc_columns, l.quick_multimedia_count,
                    sch.name AS schedule_name, t.code AS template_code, t.version AS template_version_current
             FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             JOIN schedule_slots s ON s.id = p.slot_id
             JOIN inspection_schedules sch ON sch.id = p.schedule_id
             JOIN labs l ON l.id = r.lab_id
             JOIN blocks b ON b.id = r.block_id
             LEFT JOIN checklist_templates t ON t.id = sch.template_id
             WHERE r.id = :id AND p.superseded_at IS NULL',
            ['id' => $id]
        );
    }

    public function findRequirementForLabPeriod(int $periodId, int $labId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM inspection_requirements WHERE period_id = :period_id AND lab_id = :lab_id',
            ['period_id' => $periodId, 'lab_id' => $labId]
        );
    }

    public function requirementsForUser(int $userId, bool $canSubmit = true): array
    {
        $assignedClause = 'r.assigned_exec_id = :uid';
        $unassignedClause = $canSubmit ? ' OR (r.assigned_exec_id IS NULL)' : '';

        return Database::fetchAll(
            'SELECT r.*, p.opens_at, p.due_at, p.closes_at, p.period_label,
                    CASE WHEN p.opens_at <= UTC_TIMESTAMP() AND p.closes_at > UTC_TIMESTAMP() THEN 1 ELSE 0 END AS can_start,
                    l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    l.inspection_mode, l.quick_pc_count, l.quick_pc_columns, l.quick_multimedia_count
             FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             JOIN labs l ON l.id = r.lab_id
             JOIN blocks b ON b.id = r.block_id
             WHERE p.superseded_at IS NULL
               AND (' . $assignedClause . $unassignedClause . ") AND r.status IN ('pending','overdue','reinspection_required')
             ORDER BY FIELD(r.status, 'overdue','reinspection_required','pending'), p.due_at ASC",
            ['uid' => $userId]
        );
    }

    /**
     * Missed work stays visible for the record, but is never reopened for
     * submission. It is deliberately kept separate from the action queue.
     *
     * @return array<int,array<string,mixed>>
     */
    public function missedRequirementsForUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT r.*, p.opens_at, p.due_at, p.closes_at, p.period_label,
                    l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name
             FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             JOIN labs l ON l.id = r.lab_id
             JOIN blocks b ON b.id = r.block_id
             WHERE p.superseded_at IS NULL
               AND r.assigned_exec_id = :uid
               AND r.status = \'missed\'
             ORDER BY p.due_at DESC, r.id DESC
             LIMIT 20',
            ['uid' => $userId]
        );
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function requirementsForUserPaginated(int $userId, bool $canSubmit, int $perPage = 25, int $offset = 0): array
    {
        $assignedClause = 'r.assigned_exec_id = :uid';
        $unassignedClause = $canSubmit ? ' OR (r.assigned_exec_id IS NULL)' : '';
        $clause = "p.superseded_at IS NULL
                AND (" . $assignedClause . $unassignedClause . ")
                AND r.status IN ('pending','overdue','reinspection_required')";

        $params = ['uid' => $userId];
        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             WHERE ' . $clause,
            $params
        );
        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            'SELECT r.*, p.opens_at, p.due_at, p.closes_at, p.period_label,
                    CASE WHEN p.opens_at <= UTC_TIMESTAMP() AND p.closes_at > UTC_TIMESTAMP() THEN 1 ELSE 0 END AS can_start,
                    l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    l.inspection_mode, l.quick_pc_count, l.quick_pc_columns, l.quick_multimedia_count
             FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             JOIN labs l ON l.id = r.lab_id
             JOIN blocks b ON b.id = r.block_id
             WHERE ' . $clause . '
             ORDER BY FIELD(r.status, \'overdue\',\'reinspection_required\',\'pending\'), p.due_at ASC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    public function requirementsAll(?array $filters = [], int $perPage = 25, int $offset = 0): array
    {
        $filters = $filters ?? [];
        $where = ['p.superseded_at IS NULL'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'r.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['block_id'])) {
            $where[] = 'r.block_id = :block_id';
            $params['block_id'] = (int) $filters['block_id'];
        }
        if (!empty($filters['lab_id'])) {
            $where[] = 'r.lab_id = :lab_id';
            $params['lab_id'] = (int) $filters['lab_id'];
        }
        if (!empty($filters['exec_id'])) {
            $where[] = 'r.assigned_exec_id = :exec_id';
            $params['exec_id'] = (int) $filters['exec_id'];
        }

        $clause = implode(' AND ', $where);
        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM inspection_requirements r JOIN inspection_periods p ON p.id = r.period_id WHERE ' . $clause,
            $params
        );
        $perPage = (int) $perPage;
        $offset = (int) $offset;
        $items = Database::fetchAll(
            'SELECT r.*, p.opens_at, p.due_at, p.period_label,
                    CASE WHEN p.opens_at <= UTC_TIMESTAMP() AND p.closes_at > UTC_TIMESTAMP() THEN 1 ELSE 0 END AS can_start,
                    l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    l.inspection_mode, l.quick_pc_count, l.quick_pc_columns, l.quick_multimedia_count,
                    u.full_name AS exec_name
             FROM inspection_requirements r
             JOIN inspection_periods p ON p.id = r.period_id
             JOIN labs l ON l.id = r.lab_id
             JOIN blocks b ON b.id = r.block_id
             LEFT JOIN users u ON u.id = r.assigned_exec_id
             WHERE ' . $clause . '
             ORDER BY p.due_at ASC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * University-wide submitted-inspection register used by Manager IT on the
     * main inspections screen and by the admin register. Superseded rows stay
     * visible for the audit trail but are flagged in the UI.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function allSubmittedPaginated(array $filters = [], int $perPage = 25, int $offset = 0): array
    {
        $filters = $filters ?? [];
        $where = ["i.status IN ('submitted','superseded')", 'p.superseded_at IS NULL'];
        $params = [];

        $from = (string) ($filters['from'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $where[] = 'i.inspection_date >= :from';
            $params['from'] = $from;
        }
        $to = (string) ($filters['to'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $where[] = 'i.inspection_date <= :to';
            $params['to'] = $to;
        }

        foreach (['block_id' => 'i.block_id', 'lab_id' => 'i.lab_id', 'exec_id' => 'i.inspector_id'] as $key => $column) {
            $value = (int) ($filters[$key] ?? 0);
            if ($value > 0) {
                $where[] = $column . ' = :' . $key;
                $params[$key] = $value;
            }
        }

        if (array_key_exists('allowed_inspector_ids', $filters) && is_array($filters['allowed_inspector_ids'])) {
            $where[] = self::idListPredicate($filters['allowed_inspector_ids'], 'i.inspector_id', 'visible_inspector_', $params);
        }

        $result = (string) ($filters['result'] ?? '');
        if (in_array($result, ['pass', 'fail'], true)) {
            $where[] = 'i.result = :result';
            $params['result'] = $result;
        }
        if ((string) ($filters['failed'] ?? '') === '1') {
            $where[] = 'i.failed_count > 0';
        }
        $reqStatus = (string) ($filters['req_status'] ?? '');
        if (in_array($reqStatus, ['pending', 'overdue', 'missed', 'reinspection_required', 'submitted'], true)) {
            $where[] = 'r.status = :req_status';
            $params['req_status'] = $reqStatus;
        }

        $clause = implode(' AND ', $where);
        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM inspections i
             JOIN inspection_periods p ON p.id = i.period_id
             LEFT JOIN inspection_requirements r ON r.id = i.requirement_id
             WHERE ' . $clause,
            $params
        );

        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            'SELECT i.*, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    u.full_name AS inspector_name,
                    CASE WHEN ' . self::currentClause('i') . ' THEN 0 ELSE 1 END AS is_superseded,
                    ' . self::overdueFlagClause() . ' AS overdue_flag
             FROM inspections i
             JOIN inspection_periods p ON p.id = i.period_id
             JOIN labs l ON l.id = i.lab_id
             JOIN blocks b ON b.id = i.block_id
             JOIN users u ON u.id = i.inspector_id
             LEFT JOIN inspection_requirements r ON r.id = i.requirement_id
             WHERE ' . $clause . '
             ORDER BY i.submitted_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @param array<mixed> $ids
     * @param array<string,mixed> $params
     */
    private static function idListPredicate(array $ids, string $column, string $prefix, array &$params): string
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return '1 = 0';
        }

        $placeholders = [];
        foreach ($ids as $index => $id) {
            $key = $prefix . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        return $column . ' IN (' . implode(',', $placeholders) . ')';
    }

    public function findInspection(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT i.*, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    u.full_name AS inspector_name,
                    r.status AS requirement_status,
                    p.closes_at AS reinspection_window_closes_at,
                    CASE WHEN p.id IS NOT NULL AND p.superseded_at IS NULL AND p.closes_at > UTC_TIMESTAMP()
                         THEN 1 ELSE 0 END AS reinspection_window_open,
                    ' . self::overdueFlagClause() . ' AS overdue_flag
             FROM inspections i
             JOIN labs l ON l.id = i.lab_id
             JOIN blocks b ON b.id = i.block_id
             JOIN users u ON u.id = i.inspector_id
             LEFT JOIN inspection_requirements r ON r.id = i.requirement_id
             LEFT JOIN inspection_periods p ON p.id = i.period_id
             WHERE i.id = :id',
            ['id' => $id]
        );
    }

    public function findInspectionByRef(string $ref): ?array
    {
        return Database::fetchOne(
            'SELECT i.*, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    u.full_name AS inspector_name,
                    ' . self::overdueFlagClause() . ' AS overdue_flag
             FROM inspections i
             JOIN labs l ON l.id = i.lab_id
             JOIN blocks b ON b.id = i.block_id
             JOIN users u ON u.id = i.inspector_id
             LEFT JOIN inspection_periods p ON p.id = i.period_id
             WHERE i.reference_number = :ref',
            ['ref' => $ref]
        );
    }

    public function answersFor(int $inspectionId): array
    {
        return Database::fetchAll(
            'SELECT * FROM inspection_answers WHERE inspection_id = :id ORDER BY item_sort_order ASC, id ASC',
            ['id' => $inspectionId]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function quickAssetsFor(int $inspectionId): array
    {
        return Database::fetchAll(
            'SELECT * FROM quick_inspection_assets
              WHERE inspection_id = :id
              ORDER BY FIELD(asset_type, \'pc\', \'multimedia\'), asset_no ASC',
            ['id' => $inspectionId]
        );
    }

    public function inspectionsForUser(int $userId, int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT i.*, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    CASE WHEN ' . self::currentClause('i') . ' THEN 0 ELSE 1 END AS is_superseded,
                    ' . self::overdueFlagClause() . ' AS overdue_flag
             FROM inspections i
             JOIN labs l ON l.id = i.lab_id
             JOIN blocks b ON b.id = i.block_id
             LEFT JOIN inspection_periods p ON p.id = i.period_id
             WHERE i.inspector_id = :uid
             ORDER BY i.submitted_at DESC
             LIMIT ' . (int) $limit,
            ['uid' => $userId]
        );
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function inspectionsForUserPaginated(int $userId, int $perPage = 25, int $offset = 0): array
    {
        $params = ['uid' => $userId];
        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM inspections i WHERE i.inspector_id = :uid',
            $params
        );
        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            'SELECT i.*, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name,
                    CASE WHEN ' . self::currentClause('i') . ' THEN 0 ELSE 1 END AS is_superseded,
                    ' . self::overdueFlagClause() . ' AS overdue_flag
             FROM inspections i
             JOIN labs l ON l.id = i.lab_id
             JOIN blocks b ON b.id = i.block_id
             LEFT JOIN inspection_periods p ON p.id = i.period_id
             WHERE i.inspector_id = :uid
             ORDER BY i.submitted_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    public function latestInspectionForRequirement(int $requirementId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM inspections WHERE requirement_id = :rid AND status = \'submitted\' ORDER BY id DESC LIMIT 1',
            ['rid' => $requirementId]
        );
    }

    /**
     * SQL predicate for the current, effective submission of a requirement.
     *
     * A reinspection replaces the earlier result for the same slot/lab. The
     * old row stays in the register for the audit trail, but it must never be
     * counted as a second pass/fail in dashboards or reports. The second
     * NOT EXISTS also covers older reinspections that were stored before the
     * reinspection link was written.
     */
    public static function currentClause(string $alias = 'i'): string
    {
        $alias = $alias !== '' ? preg_replace('/[^a-zA-Z0-9_]/', '', $alias) : '';
        $alias = $alias ?: 'i';

        return $alias . ".status = 'submitted'
            AND NOT EXISTS (
                SELECT 1 FROM inspections reinspection
                WHERE reinspection.reinspection_of_id = " . $alias . ".id
                  AND reinspection.status <> 'void'
            )
            AND NOT EXISTS (
                SELECT 1 FROM inspections later
                WHERE later.requirement_id = " . $alias . ".requirement_id
                  AND later.id > " . $alias . ".id
                  AND later.status <> 'void'
            )";
    }

    /**
     * Timeliness of a submission. New inspections store was_overdue; older
     * rows are derived from the saved due time so historical records keep the
     * "submitted late" flag without rewriting their stored answers or result.
     *
     * Requires inspection_periods to be joined as $periodAlias.
     */
    public static function overdueFlagClause(string $inspectionAlias = 'i', string $periodAlias = 'p'): string
    {
        $inspectionAlias = $inspectionAlias !== '' ? preg_replace('/[^a-zA-Z0-9_]/', '', $inspectionAlias) : '';
        $periodAlias = $periodAlias !== '' ? preg_replace('/[^a-zA-Z0-9_]/', '', $periodAlias) : '';
        $inspectionAlias = $inspectionAlias ?: 'i';
        $periodAlias = $periodAlias ?: 'p';

        return 'CASE WHEN ' . $inspectionAlias . '.was_overdue = 1
                OR (' . $periodAlias . '.due_at IS NOT NULL AND ' . $inspectionAlias . '.submitted_at > ' . $periodAlias . '.due_at)
            THEN 1 ELSE 0 END';
    }

    public function nextInspectionSubmissionNo(int $periodId, int $labId): int
    {
        $max = (int) Database::fetchValue(
            'SELECT COALESCE(MAX(submission_no), 0) FROM inspections WHERE period_id = :pid AND lab_id = :lid',
            ['pid' => $periodId, 'lid' => $labId]
        );
        return $max + 1;
    }

    public function generateReference(): string
    {
        $year = gmdate('Y');
        $seq = (int) Database::fetchValue('SELECT COALESCE(MAX(CAST(SUBSTRING(reference_number, 10) AS UNSIGNED)), 0) + 1 FROM inspections WHERE reference_number LIKE :pat', ['pat' => 'INS-' . $year . '-%']);
        return sprintf('INS-%s-%05d', $year, $seq);
    }
}
