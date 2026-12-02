<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AssignmentRepository;
use App\Support\Database;

/**
 * Applies assignment changes to the operational records that inherit an
 * executive.
 *
 * user_assignments is an effective-dated rule, while schedule_labs and
 * inspection_requirements hold the executive resolved at the time a target or
 * requirement was generated. Every edit, deactivation, deletion and new
 * assignment must therefore recalculate those snapshots. Submitted inspections
 * are never altered: an executive who actually performed the work keeps the
 * attribution in inspections.inspector_id and inspections.assigned_exec_id.
 */
final class AssignmentService
{
    private AssignmentRepository $assignments;

    public function __construct(?AssignmentRepository $assignments = null)
    {
        $this->assignments = $assignments ?? new AssignmentRepository();
    }

    /**
     * Lab ids governed by the supplied assignments, including every lab in a
     * block-wide assignment.
     *
     * @param array<int,array<string,mixed>> $assignments
     * @return array<int,int>
     */
    public function affectedLabIds(array $assignments): array
    {
        $ids = [];

        foreach ($assignments as $assignment) {
            if (($assignment['assignment_type'] ?? '') === 'lab') {
                $labId = (int) ($assignment['lab_id'] ?? 0);
                if ($labId > 0) {
                    $ids[$labId] = $labId;
                }

                continue;
            }

            $blockId = (int) ($assignment['block_id'] ?? 0);
            if ($blockId <= 0) {
                continue;
            }

            $rows = Database::fetchAll(
                'SELECT id FROM labs WHERE block_id = :block_id',
                ['block_id' => $blockId]
            );

            foreach ($rows as $row) {
                $labId = (int) ($row['id'] ?? 0);
                if ($labId > 0) {
                    $ids[$labId] = $labId;
                }
            }
        }

        ksort($ids);

        return array_values($ids);
    }

    /**
     * Propagate one newly created assignment to open work.
     *
     * @return array{schedule_labs:int,requirements:int}
     */
    public function afterCreate(int $assignmentId, ?int $actorId): array
    {
        $assignment = $this->assignments->find($assignmentId);

        return $assignment === null
            ? ['schedule_labs' => 0, 'requirements' => 0]
            : $this->propagate(
                $assignment,
                $this->affectedLabIds([$assignment]),
                $actorId,
                'assignment.created',
                'New assignment applied to open work.'
            );
    }

    /**
     * Propagate a batch of newly created assignments in one pass.
     *
     * @param array<int,int> $assignmentIds
     * @return array{schedule_labs:int,requirements:int}
     */
    public function afterBulkCreate(array $assignmentIds, ?int $actorId): array
    {
        $assignments = [];
        foreach ($assignmentIds as $assignmentId) {
            $assignment = $this->assignments->find((int) $assignmentId);
            if ($assignment !== null) {
                $assignments[] = $assignment;
            }
        }

        if ($assignments === []) {
            return ['schedule_labs' => 0, 'requirements' => 0];
        }

        return $this->propagate(
            end($assignments) ?: [],
            $this->affectedLabIds($assignments),
            $actorId,
            'assignment.created',
            'New assignments applied to open work.'
        );
    }

    /**
     * Propagate an edited assignment. The database row must already contain
     * the new values so executiveForLab() sees the final rule set.
     *
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     * @return array{schedule_labs:int,requirements:int}
     */
    public function afterChange(array $before, array $after, ?int $actorId): array
    {
        return $this->propagate(
            $after,
            $this->affectedLabIds([$before, $after]),
            $actorId,
            'assignment.updated',
            'Assignment edit applied to open work.'
        );
    }

    /**
     * Propagate a deactivation or permanent deletion. The database row must
     * already be inactive or removed.
     *
     * @param array<string,mixed> $before
     * @return array{schedule_labs:int,requirements:int}
     */
    public function afterRemoval(array $before, ?int $actorId, string $event): array
    {
        $after = $before;
        $after['is_active'] = 0;

        return $this->propagate(
            $after,
            $this->affectedLabIds([$before]),
            $actorId,
            $event,
            'Assignment removal applied to open work.'
        );
    }

    /**
     * Recalculate every open target and requirement from the active assignment
     * rules. Used by the explicit repair command, never by normal requests.
     *
     * @return array{schedule_labs:int,requirements:int,labs:int}
     */
    public function repairAll(?int $actorId = null): array
    {
        $rows = Database::fetchAll(
            "SELECT lab_id FROM schedule_labs
             UNION
             SELECT DISTINCT r.lab_id
               FROM inspection_requirements r
               JOIN inspection_periods p ON p.id = r.period_id
              WHERE p.superseded_at IS NULL
                AND r.status IN ('pending','overdue','reinspection_required')"
        );

        $labIds = [];
        foreach ($rows as $row) {
            $labId = (int) ($row['lab_id'] ?? 0);
            if ($labId > 0) {
                $labIds[$labId] = $labId;
            }
        }
        $labIds = array_values($labIds);

        $result = $this->propagate(
            ['id' => null],
            $labIds,
            $actorId,
            'assignment.repaired',
            'Open work recalculated from active assignment rules.'
        );
        $result['labs'] = count($labIds);

        return $result;
    }

    /**
     * Recent per-requirement reassignment history for an assignment.
     *
     * @return array<int,array<string,mixed>>
     */
    public function historyForAssignment(int $assignmentId, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));

        return Database::fetchAll(
            'SELECT h.*, p.period_label, l.code AS lab_code
               FROM inspection_requirement_reassignments h
               LEFT JOIN inspection_periods p ON p.id = h.period_id
               LEFT JOIN labs l ON l.id = h.lab_id
              WHERE h.assignment_id = :assignment_id
              ORDER BY h.created_at DESC, h.id DESC
              LIMIT :limit',
            ['assignment_id' => $assignmentId, 'limit' => $limit]
        );
    }

    /**
     * @param array<string,mixed> $assignment
     * @param array<int,int> $labIds
     * @return array{schedule_labs:int,requirements:int}
     */
    private function propagate(
        array $assignment,
        array $labIds,
        ?int $actorId,
        string $event,
        string $reason
    ): array {
        $labIds = array_values(array_unique(array_filter(array_map('intval', $labIds), static fn (int $id): bool => $id > 0)));
        if ($labIds === []) {
            return ['schedule_labs' => 0, 'requirements' => 0];
        }

        return Database::transaction(function () use ($assignment, $labIds, $actorId, $event, $reason): array {
            $scheduleCount = $this->recomputeScheduleLabs($labIds);
            $requirementCount = $this->recomputeRequirements($assignment, $labIds, $actorId, $event, $reason);

            AuditService::log('assignments.propagated', 'assignment', ($assignment['id'] ?? null) !== null
                ? (string) $assignment['id']
                : null, 'Reassignment applied to inherited records.', [
                'event'         => $event,
                'lab_ids'       => $labIds,
                'schedule_labs' => $scheduleCount,
                'requirements'  => $requirementCount,
                'reason'        => $reason,
            ]);

            return [
                'schedule_labs' => $scheduleCount,
                'requirements'  => $requirementCount,
            ];
        });
    }

    /**
     * @param array<int,int> $labIds
     */
    private function recomputeScheduleLabs(array $labIds): int
    {
        $marks = [];
        $params = [];
        foreach ($labIds as $index => $labId) {
            $key = 'lab' . $index;
            $marks[] = ':' . $key;
            $params[$key] = $labId;
        }

        $rows = Database::fetchAll(
            'SELECT sl.id, sl.lab_id, sl.assigned_exec_id, s.active_from
               FROM schedule_labs sl
               JOIN inspection_schedules s ON s.id = sl.schedule_id
              WHERE sl.is_active = 1
                AND sl.lab_id IN (' . implode(', ', $marks) . ')',
            $params
        );

        $today = gmdate('Y-m-d');
        $cache = [];
        $updated = 0;

        foreach ($rows as $row) {
            $labId = (int) ($row['lab_id'] ?? 0);
            $activeFrom = (string) ($row['active_from'] ?? '');
            $date = $activeFrom !== '' && $activeFrom >= $today ? $activeFrom : $today;
            $current = $row['assigned_exec_id'] === null ? null : (int) $row['assigned_exec_id'];
            $target = $this->resolveExecutive($labId, $date, $cache);

            if ($current === $target) {
                continue;
            }

            Database::execute(
                'UPDATE schedule_labs
                    SET assigned_exec_id = :exec_id, updated_at = NOW(6)
                  WHERE id = :id',
                ['exec_id' => $target, 'id' => (int) $row['id']]
            );
            $updated++;
        }

        return $updated;
    }

    /**
     * @param array<string,mixed> $assignment
     * @param array<int,int> $labIds
     */
    private function recomputeRequirements(
        array $assignment,
        array $labIds,
        ?int $actorId,
        string $event,
        string $reason
    ): int {
        $marks = [];
        $params = [];
        foreach ($labIds as $index => $labId) {
            $key = 'lab' . $index;
            $marks[] = ':' . $key;
            $params[$key] = $labId;
        }

        // Submitted and missed work is deliberately absent. Submitted
        // inspections are historical facts and missed windows are never
        // reopened by a later assignment change.
        $rows = Database::fetchAll(
            'SELECT r.id, r.assignment_id, r.assigned_exec_id, r.pc_start, r.pc_end, r.lab_id,
                    p.id AS period_id, p.opens_at, s.timezone
               FROM inspection_requirements r
               JOIN inspection_periods p ON p.id = r.period_id
               JOIN inspection_schedules s ON s.id = p.schedule_id
              WHERE r.lab_id IN (' . implode(', ', $marks) . ')
                AND p.superseded_at IS NULL
                AND p.closes_at > UTC_TIMESTAMP()
                AND r.status IN (\'pending\',\'overdue\',\'reinspection_required\')
              ORDER BY r.id ASC',
            $params
        );

        if ($rows === []) {
            return 0;
        }

        $before = [];
        foreach ($rows as $row) {
            $before[(int) $row['id']] = $row;
        }

        // LabSplitService is the single source of truth for open PC parts. Its
        // UPDATE inspection_requirements pass adopts legacy whole-lab rows into
        // the correct range, creates missing shares after a split, and keeps
        // submitted rows untouched.
        (new LabSplitService($this->assignments))->syncOpenRequirementsForLab($labIds, true);

        $afterRows = Database::fetchAll(
            'SELECT id, assignment_id, assigned_exec_id, lab_id
               FROM inspection_requirements
              WHERE id IN (' . implode(', ', array_keys($before)) . ')',
            []
        );
        $after = [];
        foreach ($afterRows as $row) {
            $after[(int) $row['id']] = $row;
        }

        $nameCache = [];
        $actorName = $actorId !== null ? $this->userName($actorId, $nameCache) : 'System';
        $assignmentId = (int) ($assignment['id'] ?? 0);
        $updated = 0;

        foreach ($before as $requirementId => $row) {
            $current = $row['assigned_exec_id'] === null ? null : (int) $row['assigned_exec_id'];
            $newRow = $after[$requirementId] ?? null;
            $target = $newRow !== null && $newRow['assigned_exec_id'] !== null
                ? (int) $newRow['assigned_exec_id']
                : null;

            if ($current === $target) {
                continue;
            }

            Database::execute(
                'INSERT INTO inspection_requirement_reassignments
                    (requirement_id, period_id, lab_id, assignment_id, event,
                     previous_exec_id, previous_exec_name, new_exec_id, new_exec_name,
                     actor_id, actor_name, reason, created_at)
                 VALUES
                    (:requirement_id, :period_id, :lab_id, :assignment_id, :event,
                     :previous_exec_id, :previous_exec_name, :new_exec_id, :new_exec_name,
                     :actor_id, :actor_name, :reason, NOW(6))',
                [
                    'requirement_id'     => $requirementId,
                    'period_id'          => (int) ($row['period_id'] ?? 0),
                    'lab_id'             => (int) ($row['lab_id'] ?? 0),
                    'assignment_id'      => $assignmentId > 0 ? $assignmentId : null,
                    'event'              => $event,
                    'previous_exec_id'   => $current,
                    'previous_exec_name' => $current !== null ? $this->userName($current, $nameCache) : null,
                    'new_exec_id'        => $target,
                    'new_exec_name'      => $target !== null ? $this->userName($target, $nameCache) : null,
                    'actor_id'           => $actorId,
                    'actor_name'         => $actorName,
                    'reason'             => $reason,
                ]
            );
            $updated++;
        }

        return $updated;
    }

    /**
     * @param array<string,int|null> $cache
     */
    private function resolveExecutive(int $labId, string $date, array &$cache): ?int
    {
        $key = $labId . '|' . $date;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = $this->assignments->executiveForLab($labId, $date);
        }

        return $cache[$key];
    }

    /**
     * @param array<int,string|null> $cache
     */
    private function userName(?int $userId, array &$cache = []): ?string
    {
        if ($userId === null) {
            return null;
        }

        $key = 'u' . $userId;
        if (!array_key_exists($key, $cache)) {
            $name = Database::fetchValue('SELECT full_name FROM users WHERE id = :id', ['id' => $userId]);
            $cache[$key] = $name !== null && $name !== '' ? (string) $name : null;
        }

        return $cache[$key];
    }

    /**
     * Assignment dates are local university dates; period timestamps are UTC.
     */
    private static function localDate(string $utcValue, string $timezone): string
    {
        try {
            $zone = new \DateTimeZone($timezone !== '' ? $timezone : 'Asia/Karachi');
            $utc = new \DateTimeZone('UTC');

            return (new \DateTimeImmutable($utcValue, $utc))->setTimezone($zone)->format('Y-m-d');
        } catch (\Throwable $e) {
            return substr($utcValue, 0, 10);
        }
    }
}
