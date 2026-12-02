<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Clock;
use App\Support\Database;

/**
 * Resolve who should perform a reinspection.
 *
 * The original inspector keeps the work when that person is still the active
 * owner of the requirement. Otherwise the current lab/PC-range assignee takes
 * it. When both are active but different, a manager explicitly chooses one.
 */
final class ReinspectionService
{
    private LabSplitService $split;

    public function __construct(?LabSplitService $split = null)
    {
        $this->split = $split ?? new LabSplitService();
    }

    /**
     * Candidate executives for one submitted inspection.
     *
     * @param array<string,mixed> $inspection
     * @return array<int,array{id:int,name:string,role:string,pc_start:int|null,pc_end:int|null}>
     */
    public function candidates(array $inspection): array
    {
        $requirementId = (int) ($inspection['requirement_id'] ?? 0);
        if ($requirementId <= 0) {
            return [];
        }

        $requirement = Database::fetchOne(
            'SELECT r.*, p.opens_at, s.timezone
               FROM inspection_requirements r
               JOIN inspection_periods p ON p.id = r.period_id
               JOIN inspection_schedules s ON s.id = p.schedule_id
              WHERE r.id = :id',
            ['id' => $requirementId]
        );
        if ($requirement === null) {
            return [];
        }

        $previousId = (int) ($inspection['inspector_id'] ?? 0);
        $assignedId = (int) ($requirement['assigned_exec_id'] ?? 0);
        $labId = (int) ($requirement['lab_id'] ?? ($inspection['lab_id'] ?? 0));
        $date = $this->localDate((string) ($requirement['opens_at'] ?? ''), (string) ($requirement['timezone'] ?? ''));
        $part = $this->split->partForRequirement($requirement, $date);
        $currentId = $part !== null && $part['user_id'] !== null
            ? (int) $part['user_id']
            : $assignedId;

        $ids = array_values(array_unique(array_filter([$previousId, $currentId], static fn (int $id): bool => $id > 0)));
        $users = $this->activeUsers($ids);

        $previous = $previousId > 0 ? ($users[$previousId] ?? null) : null;
        $current = $currentId > 0 ? ($users[$currentId] ?? null) : null;

        // "Still assigned" means the original inspector is still the owner of
        // this requirement or of its current lab/PC part.
        $previousStillAssigned = $previous !== null
            && ($previousId === $assignedId || $previousId === $currentId);

        $candidates = [];
        if ($previousStillAssigned) {
            $candidates[] = $this->candidate($previous, 'previous inspector', $part);
        }
        if ($current !== null && $currentId !== $previousId) {
            $candidates[] = $this->candidate($current, 'current lab assignee', $part);
        }

        if ($candidates === [] && $previous !== null) {
            $candidates[] = $this->candidate($previous, 'original inspector', $part);
        }

        return $candidates;
    }

    /**
     * Validate the posted target against the resolved candidate list.
     *
     * @param array<string,mixed> $inspection
     * @return array{target_id:int|null,error:string|null,candidates:array<int,array{id:int,name:string,role:string,pc_start:int|null,pc_end:int|null}>}
     */
    public function resolveTarget(array $inspection, int $postedTargetId): array
    {
        $candidates = $this->candidates($inspection);
        if ($candidates === []) {
            return [
                'target_id' => null,
                'error'     => 'No active executive is available to receive this reinspection.',
                'candidates'=> [],
            ];
        }

        if (count($candidates) === 1) {
            return [
                'target_id' => (int) $candidates[0]['id'],
                'error'     => null,
                'candidates'=> $candidates,
            ];
        }

        $allowed = array_map(static fn (array $candidate): int => (int) $candidate['id'], $candidates);
        if ($postedTargetId <= 0 || !in_array($postedTargetId, $allowed, true)) {
            return [
                'target_id' => null,
                'error'     => 'Choose which active executive should perform this reinspection.',
                'candidates'=> $candidates,
            ];
        }

        return [
            'target_id' => $postedTargetId,
            'error'     => null,
            'candidates'=> $candidates,
        ];
    }

    /**
     * @param array{id:int,full_name:string} $user
     * @param array{assignment_id:int|null,user_id:int|null,user_name:string|null,pc_start:int,pc_end:int}|null $part
     * @return array{id:int,name:string,role:string,pc_start:int|null,pc_end:int|null}
     */
    private function candidate(array $user, string $role, ?array $part): array
    {
        return [
            'id'       => (int) $user['id'],
            'name'     => (string) $user['full_name'],
            'role'     => $role,
            'pc_start' => $part !== null ? (int) $part['pc_start'] : null,
            'pc_end'   => $part !== null ? (int) $part['pc_end'] : null,
        ];
    }

    /**
     * @param array<int,int> $ids
     * @return array<int,array{id:int,full_name:string}>
     */
    private function activeUsers(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $marks = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $key = 'u' . $index;
            $marks[] = ':' . $key;
            $params[$key] = $id;
        }

        $rows = Database::fetchAll(
            'SELECT id, full_name
               FROM users
              WHERE id IN (' . implode(', ', $marks) . ')
                AND status = \'active\'
                AND deleted_at IS NULL',
            $params
        );

        $users = [];
        foreach ($rows as $row) {
            $users[(int) $row['id']] = [
                'id'        => (int) $row['id'],
                'full_name' => (string) $row['full_name'],
            ];
        }

        return $users;
    }

    private function localDate(string $utcValue, string $timezone): string
    {
        if ($utcValue === '') {
            return Clock::nowLocal()->format('Y-m-d');
        }

        try {
            $zone = new \DateTimeZone($timezone !== '' ? $timezone : 'Asia/Karachi');
            $utc = new \DateTimeZone('UTC');

            return (new \DateTimeImmutable($utcValue, $utc))->setTimezone($zone)->format('Y-m-d');
        } catch (\Throwable $e) {
            return substr($utcValue, 0, 10);
        }
    }
}
