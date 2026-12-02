<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AssignmentRepository;
use App\Support\Clock;
use App\Support\Database;

/**
 * PC-range rules for labs that may be split between several executives.
 *
 * Only quick-mode labs above the administrator threshold are eligible. A split
 * assignment is a set of non-overlapping, gap-free ranges covering every PC in
 * the lab. Legacy assignments without ranges still represent the whole lab.
 */
final class LabSplitService
{
    public const SETTING_KEY = 'assignments.split_pc_threshold';

    public const DEFAULT_THRESHOLD = 40;

    public const MAX_PCS = 200;

    private AssignmentRepository $assignments;

    public function __construct(?AssignmentRepository $assignments = null)
    {
        $this->assignments = $assignments ?? new AssignmentRepository();
    }

    public function threshold(): int
    {
        return max(1, min(self::MAX_PCS, SettingService::int(self::SETTING_KEY, self::DEFAULT_THRESHOLD)));
    }

    /**
     * Active quick-mode labs that are large enough to split.
     *
     * @return array<int,array<string,mixed>>
     */
    public function eligibleLabs(): array
    {
        $labs = Database::fetchAll(
            'SELECT l.id, l.block_id, l.code, l.name, l.inspection_mode, l.quick_pc_count,
                    l.quick_pc_columns, l.quick_multimedia_count,
                    b.code AS block_code, b.name AS block_name
               FROM labs l
               JOIN blocks b ON b.id = l.block_id
              WHERE l.is_active = 1 AND l.deleted_at IS NULL AND b.deleted_at IS NULL
              ORDER BY b.sort_order ASC, b.name ASC, l.sort_order ASC, l.name ASC'
        );

        return array_values(array_filter($labs, fn (array $lab): bool => $this->supportsSplit($lab)));
    }

    /**
     * @param array<string,mixed> $lab
     */
    public function labPcCount(array $lab): int
    {
        $count = (int) ($lab['quick_pc_count'] ?? 40);

        return max(1, min(self::MAX_PCS, $count > 0 ? $count : 40));
    }

    /**
     * @param array<string,mixed> $lab
     */
    public function supportsSplit(array $lab): bool
    {
        return (string) ($lab['inspection_mode'] ?? 'detailed') === 'quick'
            && $this->labPcCount($lab) > $this->threshold();
    }

    /**
     * Active assignment rows for a lab on a local date, split into work parts.
     *
     * Lab-specific assignments win over block-wide assignments, matching the
     * existing precedence rule. A legacy duplicate set without ranges is kept
     * as one whole-lab part until an administrator records explicit ranges.
     *
     * @return array<int,array{assignment_id:int|null,user_id:int|null,user_name:string|null,pc_start:int,pc_end:int}>
     */
    public function assignmentPartsForLab(int $labId, string $localDate): array
    {
        $lab = Database::fetchOne(
            'SELECT id, block_id, inspection_mode, quick_pc_count
               FROM labs
              WHERE id = :id AND deleted_at IS NULL',
            ['id' => $labId]
        );

        if ($lab === null) {
            return [];
        }

        $pcCount = $this->labPcCount($lab);
        $rows = $this->assignments->activeForLab($labId, $localDate);

        $ranged = array_values(array_filter(
            $rows,
            static fn (array $row): bool => $row['pc_start'] !== null && $row['pc_end'] !== null
        ));

        if ($ranged !== []) {
            $rows = $ranged;
        } elseif (count($rows) > 1) {
            // Existing databases may already have more than one active row
            // without ranges. Do not duplicate the whole lab until the manager
            // explicitly records a split. Keep the most recent rule, matching
            // the historical effective_from/id precedence.
            usort($rows, static function (array $left, array $right): int {
                return [(string) $right['effective_from'], (int) $right['id']]
                    <=> [(string) $left['effective_from'], (int) $left['id']];
            });
            $rows = [$rows[0]];
        }

        if ($rows === []) {
            return [[
                'assignment_id' => null,
                'user_id'       => null,
                'user_name'     => null,
                'pc_start'      => 1,
                'pc_end'        => $pcCount,
            ]];
        }

        $parts = [];
        foreach ($rows as $row) {
            [$start, $end] = $this->normalizeAssignmentRange($row, $pcCount);
            $parts[] = [
                'assignment_id' => $row['id'] !== null ? (int) $row['id'] : null,
                'user_id'       => $row['user_id'] !== null ? (int) $row['user_id'] : null,
                'user_name'     => isset($row['user_name']) ? (string) $row['user_name'] : null,
                'pc_start'      => $start,
                'pc_end'        => $end,
            ];
        }

        usort($parts, static function (array $left, array $right): int {
            return [$left['pc_start'], $left['assignment_id'] ?? 0] <=> [$right['pc_start'], $right['assignment_id'] ?? 0];
        });

        return $parts;
    }

    /**
     * Current part that owns a requirement, used by reinspection and assignment
     * propagation. The requirement's own assignment id is the strongest match;
     * exact and owner matches cover rows created before ranges were recorded.
     *
     * @param array<string,mixed> $requirement
     * @return array{assignment_id:int|null,user_id:int|null,user_name:string|null,pc_start:int,pc_end:int}|null
     */
    public function partForRequirement(array $requirement, ?string $localDate = null): ?array
    {
        $labId = (int) ($requirement['lab_id'] ?? 0);
        if ($labId <= 0) {
            return null;
        }

        $date = $localDate ?? Clock::nowLocal()->format('Y-m-d');
        $parts = $this->assignmentPartsForLab($labId, $date);
        if ($parts === []) {
            return null;
        }

        $assignmentId = (int) ($requirement['assignment_id'] ?? 0);
        if ($assignmentId > 0) {
            foreach ($parts as $part) {
                if ((int) ($part['assignment_id'] ?? 0) === $assignmentId) {
                    return $part;
                }
            }
        }

        $start = isset($requirement['pc_start']) && $requirement['pc_start'] !== null ? (int) $requirement['pc_start'] : null;
        $end = isset($requirement['pc_end']) && $requirement['pc_end'] !== null ? (int) $requirement['pc_end'] : null;
        if ($start !== null && $end !== null) {
            foreach ($parts as $part) {
                if ($part['pc_start'] === $start && $part['pc_end'] === $end) {
                    return $part;
                }
            }
        }

        $execId = (int) ($requirement['assigned_exec_id'] ?? 0);
        if ($execId > 0) {
            foreach ($parts as $part) {
                if ((int) ($part['user_id'] ?? 0) === $execId) {
                    return $part;
                }
            }
        }

        return count($parts) === 1 ? $parts[0] : null;
    }

    /**
     * Validate a user-entered split. Ranges must be consecutive, unique by
     * executive and cover the complete PC grid.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,string>
     */
    public function validateSplitRows(array $rows, int $pcCount): array
    {
        $errors = [];
        $normalized = [];
        $seenUsers = [];

        foreach ($rows as $index => $row) {
            $line = $index + 1;
            $userId = (int) ($row['user_id'] ?? 0);
            $start = (int) ($row['pc_start'] ?? 0);
            $end = (int) ($row['pc_end'] ?? 0);

            if ($userId <= 0) {
                $errors[] = 'Choose an executive for row ' . $line . '.';
                continue;
            }
            if (isset($seenUsers[$userId])) {
                $errors[] = 'Each executive may appear only once in a split assignment.';
            }
            $seenUsers[$userId] = true;

            if ($start < 1 || $end < 1 || $start > $pcCount || $end > $pcCount) {
                $errors[] = 'PC ranges must stay between 1 and ' . $pcCount . '.';
                continue;
            }
            if ($start > $end) {
                $errors[] = 'The start PC must not be after the end PC on row ' . $line . '.';
                continue;
            }

            $normalized[] = ['user_id' => $userId, 'pc_start' => $start, 'pc_end' => $end];
        }

        if (count($rows) < 2) {
            $errors[] = 'A split assignment needs at least two executives.';
        }

        if ($errors !== []) {
            return array_values(array_unique($errors));
        }

        usort($normalized, static fn (array $left, array $right): int => $left['pc_start'] <=> $right['pc_start']);
        $expected = 1;
        foreach ($normalized as $row) {
            if ($row['pc_start'] !== $expected) {
                $errors[] = $row['pc_start'] > $expected
                    ? 'PC ' . $expected . ' is not included in any range.'
                    : 'PC ranges overlap.';
                break;
            }
            $expected = $row['pc_end'] + 1;
        }

        if ($errors === [] && $expected !== $pcCount + 1) {
            $errors[] = 'The ranges must cover all PCs from 1 to ' . $pcCount . '.';
        }

        return array_values(array_unique($errors));
    }

    /**
     * @param array<string,mixed> $left
     * @param array<string,mixed> $right
     */
    public function rangesOverlap(array $left, array $right, int $pcCount): bool
    {
        [$leftStart, $leftEnd] = $this->normalizeAssignmentRange($left, $pcCount);
        [$rightStart, $rightEnd] = $this->normalizeAssignmentRange($right, $pcCount);

        return $leftStart <= $rightEnd && $rightStart <= $leftEnd;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{0:int,1:int}
     */
    public function normalizeAssignmentRange(array $row, int $pcCount): array
    {
        $start = isset($row['pc_start']) && $row['pc_start'] !== null ? (int) $row['pc_start'] : 1;
        $end = isset($row['pc_end']) && $row['pc_end'] !== null ? (int) $row['pc_end'] : $pcCount;

        $start = max(1, min($pcCount, $start));
        $end = max(1, min($pcCount, $end));

        if ($start > $end) {
            [$start, $end] = [1, $pcCount];
        }

        return [$start, $end];
    }

    /**
     * Create or align one requirement per active part for a generated period.
     *
     * Existing submitted/missed rows are never rewritten. Actionable rows are
     * adopted so a lab that is split after generation gains the missing share
     * without losing its current work item.
     *
     * @param array{created?:int} $summary
     */
    public function syncPeriodParts(
        int $periodId,
        int $labId,
        int $blockId,
        string $dueAt,
        string $localDate,
        bool $assignExecForExisting = true,
        ?array &$summary = null
    ): int {
        $parts = $this->assignmentPartsForLab($labId, $localDate);
        if ($parts === []) {
            return 0;
        }

        $existing = Database::fetchAll(
            'SELECT id, assignment_id, assigned_exec_id, pc_start, pc_end, status, submitted_inspection_id
               FROM inspection_requirements
              WHERE period_id = :period_id AND lab_id = :lab_id
              ORDER BY id ASC',
            ['period_id' => $periodId, 'lab_id' => $labId]
        );

        $actionable = ['pending', 'overdue', 'reinspection_required'];
        $used = [];
        $created = 0;

        foreach ($parts as $part) {
            $match = null;

            if (($part['assignment_id'] ?? null) !== null) {
                foreach ($existing as $row) {
                    if (!isset($used[(int) $row['id']])
                        && $row['assignment_id'] !== null
                        && (int) $row['assignment_id'] === (int) $part['assignment_id']) {
                        $match = $row;
                        break;
                    }
                }
            }

            if ($match === null) {
                foreach ($existing as $row) {
                    if (isset($used[(int) $row['id']])) {
                        continue;
                    }
                    if ($row['pc_start'] !== null && $row['pc_end'] !== null
                        && (int) $row['pc_start'] === (int) $part['pc_start']
                        && (int) $row['pc_end'] === (int) $part['pc_end']) {
                        $match = $row;
                        break;
                    }
                }
            }

            if ($match === null) {
                foreach ($existing as $row) {
                    if (isset($used[(int) $row['id']])
                        || !in_array((string) $row['status'], $actionable, true)) {
                        continue;
                    }
                    if ($row['assignment_id'] === null || $row['pc_start'] === null || $row['pc_end'] === null) {
                        $match = $row;
                        break;
                    }
                }
            }

            if ($match === null) {
                foreach ($existing as $row) {
                    if (isset($used[(int) $row['id']])
                        || !in_array((string) $row['status'], $actionable, true)
                        || $row['pc_start'] === null || $row['pc_end'] === null) {
                        continue;
                    }
                    $rowStart = (int) $row['pc_start'];
                    $rowEnd = (int) $row['pc_end'];
                    if ($rowStart >= (int) $part['pc_start'] && $rowEnd <= (int) $part['pc_end']) {
                        $match = $row;
                        break;
                    }
                }
            }

            if ($match === null) {
                Database::execute(
                    'INSERT INTO inspection_requirements
                        (period_id, lab_id, block_id, assignment_id, assigned_exec_id, pc_start, pc_end,
                         status, due_at, created_at, updated_at)
                     VALUES
                        (:period_id, :lab_id, :block_id, :assignment_id, :assigned_exec_id, :pc_start, :pc_end,
                         \'pending\', :due_at, NOW(6), NOW(6))',
                    [
                        'period_id'        => $periodId,
                        'lab_id'           => $labId,
                        'block_id'         => $blockId,
                        'assignment_id'    => $part['assignment_id'],
                        'assigned_exec_id' => $part['user_id'],
                        'pc_start'         => $part['pc_start'],
                        'pc_end'           => $part['pc_end'],
                        'due_at'           => $dueAt,
                    ]
                );
                $created++;
                continue;
            }

            $used[(int) $match['id']] = true;
            if (!in_array((string) $match['status'], $actionable, true)) {
                continue;
            }

            $setExec = $assignExecForExisting
                || $match['assignment_id'] === null
                || $match['pc_start'] === null
                || $match['pc_end'] === null;

            Database::execute(
                'UPDATE inspection_requirements
                    SET assignment_id = :assignment_id,
                        assigned_exec_id = ' . ($setExec ? ':assigned_exec_id' : 'assigned_exec_id') . ',
                        pc_start = :pc_start,
                        pc_end = :pc_end,
                        updated_at = NOW(6)
                  WHERE id = :id',
                array_merge([
                    'assignment_id' => $part['assignment_id'],
                    'pc_start'      => $part['pc_start'],
                    'pc_end'        => $part['pc_end'],
                    'id'            => (int) $match['id'],
                ], $setExec ? ['assigned_exec_id' => $part['user_id']] : [])
            );
        }

        foreach ($existing as $row) {
            $id = (int) $row['id'];
            if (isset($used[$id]) || !in_array((string) $row['status'], $actionable, true)) {
                continue;
            }
            if ($row['submitted_inspection_id'] !== null && (int) $row['submitted_inspection_id'] > 0) {
                continue;
            }
            $inspectionCount = (int) Database::fetchValue(
                'SELECT COUNT(*) FROM inspections WHERE requirement_id = :id',
                ['id' => $id]
            );
            if ($inspectionCount === 0) {
                Database::execute('DELETE FROM inspection_requirements WHERE id = :id', ['id' => $id]);
            }
        }

        if ($summary !== null) {
            $summary['created'] = (int) ($summary['created'] ?? 0) + $created;
        }

        return $created;
    }

    /**
     * Align all still-open generated periods after assignment rows change.
     *
     * @param array<int,int> $labIds
     */
    public function syncOpenRequirementsForLab(array $labIds, bool $assignExecForExisting = false, ?string $localDate = null): int
    {
        $labIds = array_values(array_unique(array_filter(array_map('intval', $labIds), static fn (int $id): bool => $id > 0)));
        if ($labIds === []) {
            return 0;
        }

        $marks = [];
        $params = [];
        foreach ($labIds as $index => $labId) {
            $key = 'split_lab_' . $index;
            $marks[] = ':' . $key;
            $params[$key] = $labId;
        }

        $rows = Database::fetchAll(
            'SELECT DISTINCT r.period_id, r.lab_id, r.block_id, p.opens_at, p.due_at, s.timezone
               FROM inspection_requirements r
               JOIN inspection_periods p ON p.id = r.period_id
               JOIN inspection_schedules s ON s.id = p.schedule_id
              WHERE r.lab_id IN (' . implode(', ', $marks) . ')
                AND p.superseded_at IS NULL
                AND p.closes_at > UTC_TIMESTAMP()',
            $params
        );

        // An open requirement must follow the assignment rules that are active
        // now, not the rules that applied when its period was generated. A lab
        // split today therefore redistributes work that opened earlier but is
        // still actionable, while future-dated assignments stay inactive until
        // their effective date.
        $effectiveDate = $localDate ?? Clock::nowLocal()->format('Y-m-d');

        $created = 0;
        foreach ($rows as $row) {
            $summary = ['created' => 0];
            $this->syncPeriodParts(
                (int) $row['period_id'],
                (int) $row['lab_id'],
                (int) $row['block_id'],
                (string) ($row['due_at'] ?? ''),
                $effectiveDate,
                $assignExecForExisting,
                $summary
            );
            $created += (int) $summary['created'];
        }

        return $created;
    }
}
