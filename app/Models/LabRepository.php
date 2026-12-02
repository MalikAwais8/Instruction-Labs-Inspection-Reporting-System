<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Data access for labs.
 */
final class LabRepository
{
    private const COLUMNS = 'l.id, l.block_id, l.code, l.name, l.room_no, l.floor, l.description,
        l.is_active, l.requires_inspection, l.inspection_mode, l.quick_pc_count, l.quick_pc_columns,
        l.quick_multimedia_count, l.sort_order, l.created_by, l.created_at, l.updated_at, l.deleted_at';

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM labs l WHERE l.id = :id AND l.deleted_at IS NULL',
            ['id' => $id]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByCode(int $blockId, string $code): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM labs l
             WHERE l.block_id = :block_id AND l.code = :code AND l.deleted_at IS NULL',
            ['block_id' => $blockId, 'code' => $code]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function allActive(): array
    {
        return Database::fetchAll(
            'SELECT l.id, l.block_id, l.code, l.name, l.room_no, l.floor,
                    l.inspection_mode, l.quick_pc_count, l.quick_pc_columns, l.quick_multimedia_count,
                    b.name AS block_name, b.code AS block_code
             FROM labs l
             JOIN blocks b ON b.id = l.block_id
             WHERE l.is_active = 1 AND l.deleted_at IS NULL AND b.deleted_at IS NULL
             ORDER BY b.sort_order ASC, b.name ASC, l.sort_order ASC, l.name ASC'
        );
    }

    /**
     * Every non-deleted lab, in the same order used by the paginated list.
     *
     * @return array<int,array<string,mixed>>
     */
    public function allSelectable(): array
    {
        return Database::fetchAll(
            'SELECT l.id, l.block_id, l.code, l.name, l.room_no, l.floor, l.description,
                    l.is_active, l.requires_inspection, l.inspection_mode, l.quick_pc_count,
                    l.quick_pc_columns, l.quick_multimedia_count, l.sort_order, l.created_at,
                    b.name AS block_name, b.code AS block_code
             FROM labs l
             JOIN blocks b ON b.id = l.block_id
             WHERE l.deleted_at IS NULL
             ORDER BY b.sort_order ASC, b.name ASC, l.sort_order ASC, l.name ASC'
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO labs (block_id, code, name, room_no, floor, description, is_active,
                requires_inspection, inspection_mode, quick_pc_count, quick_pc_columns,
                quick_multimedia_count, sort_order, created_by, created_at, updated_at)
             VALUES (:block_id, :code, :name, :room_no, :floor, :description, :is_active,
                :requires_inspection, :inspection_mode, :quick_pc_count, :quick_pc_columns,
                :quick_multimedia_count, :sort_order, :created_by, NOW(6), NOW(6))',
            [
                'block_id'              => (int) ($data['block_id'] ?? 0),
                'code'                  => (string) ($data['code'] ?? ''),
                'name'                  => (string) ($data['name'] ?? ''),
                'room_no'               => $data['room_no'] ?? null,
                'floor'                 => $data['floor'] ?? null,
                'description'           => $data['description'] ?? null,
                'is_active'             => (int) ($data['is_active'] ?? 1),
                'requires_inspection'   => (int) ($data['requires_inspection'] ?? 1),
                'inspection_mode'       => (string) ($data['inspection_mode'] ?? 'detailed'),
                'quick_pc_count'        => (int) ($data['quick_pc_count'] ?? 40),
                'quick_pc_columns'      => (int) ($data['quick_pc_columns'] ?? 4),
                'quick_multimedia_count'=> (int) ($data['quick_multimedia_count'] ?? 1),
                'sort_order'            => (int) ($data['sort_order'] ?? 0),
                'created_by'            => $data['created_by'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $allowed = ['block_id', 'code', 'name', 'room_no', 'floor', 'description', 'is_active',
            'requires_inspection', 'inspection_mode', 'quick_pc_count', 'quick_pc_columns',
            'quick_multimedia_count', 'sort_order', 'deleted_at'];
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
            'UPDATE labs SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $params
        );
    }

    public function softDelete(int $id): void
    {
        Database::execute(
            'UPDATE labs SET deleted_at = NOW(6), is_active = 0, updated_at = NOW(6) WHERE id = :id',
            ['id' => $id]
        );
    }

    public function restore(int $id): void
    {
        Database::execute(
            'UPDATE labs SET deleted_at = NULL, is_active = 1, updated_at = NOW(6) WHERE id = :id',
            ['id' => $id]
        );
    }

    /**
     * Paginated lab register joined to blocks.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(array $filters, int $perPage, int $offset): array
    {
        $where = ['l.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['search'])) {
            $where[] = '(l.code LIKE :search OR l.name LIKE :search OR l.room_no LIKE :search OR b.name LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['block_id'])) {
            $where[] = 'l.block_id = :block_id';
            $params['block_id'] = (int) $filters['block_id'];
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $where[] = 'l.is_active = :status';
            $params['status'] = (int) $filters['status'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM labs l JOIN blocks b ON b.id = l.block_id WHERE ' . $clause,
            $params
        );

        $items = Database::fetchAll(
            'SELECT l.id, l.block_id, l.code, l.name, l.room_no, l.floor, l.description,
                    l.is_active, l.requires_inspection, l.inspection_mode, l.quick_pc_count,
                    l.quick_pc_columns, l.quick_multimedia_count, l.sort_order, l.created_at,
                    b.name AS block_name, b.code AS block_code
             FROM labs l
             JOIN blocks b ON b.id = l.block_id
             WHERE ' . $clause . '
             ORDER BY b.sort_order ASC, b.name ASC, l.sort_order ASC, l.name ASC
             LIMIT :limit OFFSET :offset',
            array_merge($params, ['limit' => $perPage, 'offset' => $offset])
        );

        return ['items' => $items, 'total' => $total];
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM labs WHERE id = :id', ['id' => $id]);
    }
}
