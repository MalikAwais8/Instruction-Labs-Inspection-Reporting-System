<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Data access for campus blocks (buildings).
 */
final class BlockRepository
{
    private const COLUMNS = 'id, code, name, description, address, is_active, sort_order,
        created_by, created_at, updated_at, deleted_at';

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM blocks WHERE id = :id AND deleted_at IS NULL',
            ['id' => $id]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM blocks WHERE code = :code AND deleted_at IS NULL',
            ['code' => $code]
        );
    }

    /**
     * All active blocks ordered for dropdowns.
     *
     * @return array<int,array<string,mixed>>
     */
    public function allActive(): array
    {
        return Database::fetchAll(
            'SELECT id, code, name, address FROM blocks
             WHERE is_active = 1 AND deleted_at IS NULL
             ORDER BY sort_order ASC, name ASC'
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO blocks (code, name, description, address, is_active, sort_order, created_by, created_at, updated_at)
             VALUES (:code, :name, :description, :address, :is_active, :sort_order, :created_by, NOW(6), NOW(6))',
            [
                'code'        => (string) ($data['code'] ?? ''),
                'name'        => (string) ($data['name'] ?? ''),
                'description' => $data['description'] ?? null,
                'address'     => $data['address'] ?? null,
                'is_active'   => (int) ($data['is_active'] ?? 1),
                'sort_order'  => (int) ($data['sort_order'] ?? 0),
                'created_by'  => $data['created_by'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $allowed = ['code', 'name', 'description', 'address', 'is_active', 'sort_order', 'deleted_at'];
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
            'UPDATE blocks SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $params
        );
    }

    public function softDelete(int $id): void
    {
        Database::execute(
            'UPDATE blocks SET deleted_at = NOW(6), is_active = 0, updated_at = NOW(6) WHERE id = :id',
            ['id' => $id]
        );
    }

    public function restore(int $id): void
    {
        Database::execute(
            'UPDATE blocks SET deleted_at = NULL, is_active = 1, updated_at = NOW(6) WHERE id = :id',
            ['id' => $id]
        );
    }

    public function countLabs(int $blockId, bool $activeOnly = true): int
    {
        $sql = 'SELECT COUNT(*) FROM labs WHERE block_id = :block_id AND deleted_at IS NULL';

        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }

        return (int) Database::fetchValue($sql, ['block_id' => $blockId]);
    }

    /**
     * Paginated block register with lab counts.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(array $filters, int $perPage, int $offset): array
    {
        $where = ['b.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['search'])) {
            $where[] = '(b.code LIKE :search OR b.name LIKE :search OR b.address LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $where[] = 'b.is_active = :status';
            $params['status'] = (int) $filters['status'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM blocks b WHERE ' . $clause,
            $params
        );

        $perPage = (int) $perPage;
        $offset = (int) $offset;
        $items = Database::fetchAll(
            'SELECT b.id, b.code, b.name, b.description, b.address, b.is_active, b.sort_order, b.created_at,
                    (SELECT COUNT(*) FROM labs l WHERE l.block_id = b.id AND l.deleted_at IS NULL) AS lab_count,
                    (SELECT COUNT(*) FROM labs l WHERE l.block_id = b.id AND l.deleted_at IS NULL AND l.is_active = 1) AS active_lab_count
             FROM blocks b WHERE ' . $clause . '
             ORDER BY b.sort_order ASC, b.name ASC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM blocks WHERE id = :id', ['id' => $id]);
    }
}
