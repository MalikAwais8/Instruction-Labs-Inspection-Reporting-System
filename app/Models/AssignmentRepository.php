<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Clock;
use App\Support\Database;

/**
 * Data access for user scope assignments (block or lab responsibility).
 *
 * Overlap rule: the same user + scope may have at most one *active* row
 * whose date ranges intersect. Date arithmetic is done in SQL.
 */
final class AssignmentRepository
{
    private const COLUMNS = 'a.id, a.user_id, a.assignment_type, a.block_id, a.lab_id,
        a.pc_start, a.pc_end, a.effective_from, a.effective_to, a.is_active, a.note, a.assigned_by,
        a.created_at, a.updated_at';

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM user_assignments a WHERE a.id = :id',
            ['id' => $id]
        );
    }

    /**
     * Resolve the executive responsible for a lab on a given date.
     * A lab-specific assignment wins over a block-wide assignment.
     */
    public function executiveForLab(int $labId, string $date): ?int
    {
        $rows = $this->activeForLab($labId, $date);
        $row = $rows[0] ?? null;

        return $row !== null && $row['user_id'] !== null ? (int) $row['user_id'] : null;
    }

    /**
     * Active assignment rows for a lab on a local date.
     *
     * Lab-specific rows win over block-wide rows. Only active users who are not
     * soft-deleted are returned, because a suspended/deleted executive cannot be
     * the current assignee for reinspection or split work.
     *
     * @return array<int,array{id:int,user_id:int,user_name:string,assignment_type:string,block_id:int|null,lab_id:int|null,pc_start:int|null,pc_end:int|null,effective_from:string,effective_to:string|null,is_active:int}>
     */
    public function activeForLab(int $labId, string $date): array
    {
        $sql = 'SELECT a.id, a.user_id, u.full_name AS user_name, a.assignment_type, a.block_id, a.lab_id,
                       a.pc_start, a.pc_end, a.effective_from, a.effective_to, a.is_active
                  FROM user_assignments a
                  JOIN users u ON u.id = a.user_id
                 WHERE a.assignment_type = :lab_type
                   AND a.lab_id = :lab_id
                   AND a.is_active = 1
                   AND u.deleted_at IS NULL
                   AND u.status = \'active\'
                   AND a.effective_from <= :lab_date
                   AND (a.effective_to IS NULL OR a.effective_to >= :lab_date_end)
                 ORDER BY a.pc_start ASC, a.effective_from DESC, a.id DESC';

        $rows = Database::fetchAll($sql, [
            'lab_type'     => 'lab',
            'lab_id'       => $labId,
            'lab_date'     => $date,
            'lab_date_end' => $date,
        ]);

        if ($rows === []) {
            $rows = Database::fetchAll(
                'SELECT a.id, a.user_id, u.full_name AS user_name, a.assignment_type, a.block_id, a.lab_id,
                        a.pc_start, a.pc_end, a.effective_from, a.effective_to, a.is_active
                   FROM user_assignments a
                   JOIN users u ON u.id = a.user_id
                   JOIN labs l ON l.id = :block_lab_id
                  WHERE a.assignment_type = :block_type
                    AND a.block_id = l.block_id
                    AND a.is_active = 1
                    AND u.deleted_at IS NULL
                    AND u.status = \'active\'
                    AND a.effective_from <= :block_date
                    AND (a.effective_to IS NULL OR a.effective_to >= :block_date_end)
                  ORDER BY a.pc_start ASC, a.effective_from DESC, a.id DESC',
                [
                    'block_lab_id'   => $labId,
                    'block_type'     => 'block',
                    'block_date'     => $date,
                    'block_date_end' => $date,
                ]
            );
        }

        return array_values(array_map(static function (array $row): array {
            $row['id'] = (int) ($row['id'] ?? 0);
            $row['user_id'] = (int) ($row['user_id'] ?? 0);
            $row['user_name'] = (string) ($row['user_name'] ?? '');
            $row['assignment_type'] = (string) ($row['assignment_type'] ?? 'lab');
            $row['block_id'] = $row['block_id'] !== null ? (int) $row['block_id'] : null;
            $row['lab_id'] = $row['lab_id'] !== null ? (int) $row['lab_id'] : null;
            $row['pc_start'] = $row['pc_start'] !== null ? (int) $row['pc_start'] : null;
            $row['pc_end'] = $row['pc_end'] !== null ? (int) $row['pc_end'] : null;
            $row['is_active'] = (int) ($row['is_active'] ?? 0);

            return $row;
        }, $rows));
    }

    /**
     * Active block/lab scopes for one account on a given date.
     *
     * Used wherever a self-scoped actor needs a picker limited to their own
     * assignments. Date rules match executiveForLab(): active rows whose
     * effective range covers the date.
     *
     * @return array{block_ids:array<int,int>,lab_ids:array<int,int>}
     */
    public function activeScopes(int $userId, ?string $date = null): array
    {
        $scopes = ['block_ids' => [], 'lab_ids' => []];
        if ($userId <= 0) {
            return $scopes;
        }

        $onDate = $date ?? Clock::nowLocal()->format('Y-m-d');

        try {
            $rows = Database::fetchAll(
                'SELECT assignment_type, block_id, lab_id
                   FROM user_assignments
                  WHERE user_id = :uid
                    AND is_active = 1
                    AND effective_from <= :on_date
                    AND (effective_to IS NULL OR effective_to >= :on_date)',
                ['uid' => $userId, 'on_date' => $onDate]
            );
        } catch (\Throwable $e) {
            return $scopes;
        }

        foreach ($rows as $row) {
            if ((string) ($row['assignment_type'] ?? '') === 'block') {
                $scopes['block_ids'][] = (int) ($row['block_id'] ?? 0);
            } elseif ((string) ($row['assignment_type'] ?? '') === 'lab') {
                $scopes['lab_ids'][] = (int) ($row['lab_id'] ?? 0);
            }
        }

        $scopes['block_ids'] = array_values(array_unique(array_filter($scopes['block_ids'], static fn (int $id): bool => $id > 0)));
        $scopes['lab_ids'] = array_values(array_unique(array_filter($scopes['lab_ids'], static fn (int $id): bool => $id > 0)));

        return $scopes;
    }

    /**
     * Check whether an active overlapping assignment already exists.
     *
     * @param array<string,mixed> $candidate user_id, assignment_type, block_id, lab_id, effective_from, effective_to
     * @param int|null $ignoreId exclude this row (edit case)
     */
    public function hasOverlap(array $candidate, ?int $ignoreId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM user_assignments a
                WHERE a.user_id = :user_id
                  AND a.assignment_type = :assignment_type
                  AND a.is_active = 1
                  AND a.effective_from <= COALESCE(:effective_to, DATE \'2999-12-31\')
                  AND COALESCE(a.effective_to, DATE \'2999-12-31\') >= :effective_from';

        $params = [
            'user_id'         => (int) $candidate['user_id'],
            'assignment_type' => (string) $candidate['assignment_type'],
            'effective_from'  => (string) $candidate['effective_from'],
            'effective_to'    => $candidate['effective_to'] ?? null,
        ];

        if ($candidate['assignment_type'] === 'block') {
            $sql .= ' AND a.block_id = :block_id';
            $params['block_id'] = (int) $candidate['block_id'];
        } else {
            $sql .= ' AND a.lab_id = :lab_id';
            $params['lab_id'] = (int) $candidate['lab_id'];
        }

        if ($ignoreId !== null) {
            $sql .= ' AND a.id != :ignore_id';
            $params['ignore_id'] = $ignoreId;
        }

        return (int) Database::fetchValue($sql, $params) > 0;
    }

    /**
     * Active lab rows for a date range, including user labels. Used when an
     * administrator replaces a whole-lab assignment with explicit PC parts.
     *
     * @return array<int,array<string,mixed>>
     */
    public function activeLabRowsForRange(int $labId, string $from, ?string $to): array
    {
        return Database::fetchAll(
            'SELECT a.*, u.full_name AS user_name, u.email AS user_email
               FROM user_assignments a
               JOIN users u ON u.id = a.user_id
              WHERE a.assignment_type = \'lab\'
                AND a.lab_id = :lab_id
                AND a.is_active = 1
                AND a.effective_from <= COALESCE(:effective_to, DATE \'2999-12-31\')
                AND COALESCE(a.effective_to, DATE \'2999-12-31\') >= :effective_from
              ORDER BY a.pc_start ASC, a.id ASC',
            [
                'lab_id'         => $labId,
                'effective_from' => $from,
                'effective_to'   => $to !== '' ? $to : null,
            ]
        );
    }

    /**
     * Whether an active assignment already owns any PC in the supplied lab
     * range. Date overlap is checked as well as PC overlap.
     *
     * @param array<string,mixed> $candidate
     */
    public function hasRangeOverlap(array $candidate, ?int $ignoreId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM user_assignments a
                 WHERE a.assignment_type = :assignment_type
                   AND a.lab_id = :lab_id
                   AND a.is_active = 1
                   AND a.effective_from <= COALESCE(:effective_to, DATE \'2999-12-31\')
                   AND COALESCE(a.effective_to, DATE \'2999-12-31\') >= :effective_from
                   AND COALESCE(a.pc_start, 1) <= :pc_end
                   AND COALESCE(a.pc_end, 2147483647) >= :pc_start';
        $params = [
            'assignment_type' => (string) ($candidate['assignment_type'] ?? 'lab'),
            'lab_id'          => (int) ($candidate['lab_id'] ?? 0),
            'effective_from'  => (string) ($candidate['effective_from'] ?? ''),
            'effective_to'    => $candidate['effective_to'] ?? null,
            'pc_start'        => (int) ($candidate['pc_start'] ?? 1),
            'pc_end'          => (int) ($candidate['pc_end'] ?? 2147483647),
        ];

        if ($ignoreId !== null) {
            $sql .= ' AND a.id != :ignore_id';
            $params['ignore_id'] = $ignoreId;
        }

        return (int) Database::fetchValue($sql, $params) > 0;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $type = (string) ($data['assignment_type'] ?? 'block');
        $pcStart = $data['pc_start'] ?? null;
        $pcEnd = $data['pc_end'] ?? null;
        if ($type !== 'lab' || $pcStart === null || $pcEnd === null) {
            $pcStart = null;
            $pcEnd = null;
        }

        return Database::insert(
            'INSERT INTO user_assignments (user_id, assignment_type, block_id, lab_id,
                pc_start, pc_end, effective_from, effective_to, is_active, note, assigned_by, created_at, updated_at)
             VALUES (:user_id, :assignment_type, :block_id, :lab_id,
                :pc_start, :pc_end, :effective_from, :effective_to, :is_active, :note, :assigned_by, NOW(6), NOW(6))',
            [
                'user_id'         => (int) ($data['user_id'] ?? 0),
                'assignment_type' => $type,
                'block_id'        => $type === 'block' ? (int) ($data['block_id'] ?? 0) : null,
                'lab_id'          => $type === 'lab' ? (int) ($data['lab_id'] ?? 0) : null,
                'pc_start'        => $pcStart !== null ? (int) $pcStart : null,
                'pc_end'          => $pcEnd !== null ? (int) $pcEnd : null,
                'effective_from'  => (string) ($data['effective_from'] ?? ''),
                'effective_to'    => $data['effective_to'] ?? null,
                'is_active'       => (int) ($data['is_active'] ?? 1),
                'note'            => $data['note'] ?? null,
                'assigned_by'     => $data['assigned_by'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $allowed = ['user_id', 'assignment_type', 'block_id', 'lab_id', 'pc_start', 'pc_end',
            'effective_from', 'effective_to', 'is_active', 'note'];
        $sets = [];
        $params = ['id' => $id];

        foreach ($data as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }

            $sets[] = $column . ' = :' . $column;
            $params[$column] = is_bool($value) ? (int) $value : $value;
        }

        if ($sets === []) {
            return;
        }

        $sets[] = 'updated_at = NOW(6)';

        Database::execute(
            'UPDATE user_assignments SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $params
        );
    }

    public function deactivate(int $id): void
    {
        Database::execute(
            'UPDATE user_assignments SET is_active = 0, updated_at = NOW(6) WHERE id = :id',
            ['id' => $id]
        );
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM user_assignments WHERE id = :id', ['id' => $id]);
    }

    /**
     * Paginated assignment register with scope and user labels.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(array $filters, int $perPage, int $offset): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['search'])) {
            $where[] = '(u.full_name LIKE :search OR u.email LIKE :search OR b.name LIKE :search
                OR l.name LIKE :search OR a.note LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['user_id'])) {
            $where[] = 'a.user_id = :user_id';
            $params['user_id'] = (int) $filters['user_id'];
        }

        if (array_key_exists('allowed_user_ids', $filters) && is_array($filters['allowed_user_ids'])) {
            $where[] = self::idListPredicate($filters['allowed_user_ids'], 'a.user_id', 'visible_user_', $params);
        }

        if (!empty($filters['role_code'])) {
            $where[] = 'EXISTS (
                            SELECT 1 FROM user_roles ur
                            JOIN roles r ON r.id = ur.role_id
                            WHERE ur.user_id = a.user_id AND r.code = :role_code
                        )';
            $params['role_code'] = (string) $filters['role_code'];
        }

        if (!empty($filters['assignment_type'])) {
            $where[] = 'a.assignment_type = :assignment_type';
            $params['assignment_type'] = (string) $filters['assignment_type'];
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $where[] = 'a.is_active = :status';
            $params['status'] = (int) $filters['status'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM user_assignments a
             JOIN users u ON u.id = a.user_id
             LEFT JOIN blocks b ON b.id = a.block_id
             LEFT JOIN labs l ON l.id = a.lab_id
             WHERE ' . $clause,
            $params
        );

        $items = Database::fetchAll(
            "SELECT a.id, a.user_id, a.assignment_type, a.block_id, a.lab_id, a.pc_start, a.pc_end,
                    a.effective_from, a.effective_to, a.is_active, a.note, a.created_at,
                    u.full_name AS user_name, u.email AS user_email,
                    b.name AS block_name, b.code AS block_code,
                    l.name AS lab_name, l.code AS lab_code,
                    (SELECT CONCAT(u2.full_name, ' / ', u2.email) FROM users u2 WHERE u2.id = a.assigned_by) AS assigned_by_name
             FROM user_assignments a
             JOIN users u ON u.id = a.user_id
             LEFT JOIN blocks b ON b.id = a.block_id
             LEFT JOIN labs l ON l.id = a.lab_id
             WHERE $clause
             ORDER BY a.is_active DESC, u.full_name ASC, a.effective_from DESC
             LIMIT :limit OFFSET :offset",
            array_merge($params, ['limit' => $perPage, 'offset' => $offset])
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
}
