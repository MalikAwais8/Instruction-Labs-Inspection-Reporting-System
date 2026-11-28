<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Read/soft-delete access to generated report history.
 */
final class ReportGenerationRepository
{
    /**
     * Active generation history visible to the signed-in user.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(int $limit, bool $includeAll, ?int $userId): array
    {
        $params = ['limit' => max(1, $limit)];
        $scope = '1 = 1';

        if (!$includeAll) {
            $scope = 'g.generated_by = :uid';
            $params['uid'] = $userId ?? 0;
        }

        return Database::fetchAll(
            "SELECT g.*, COALESCE(g.generated_by_name, u.full_name, 'Deleted user') AS generated_by_name
             FROM report_generations g
             LEFT JOIN users u ON u.id = g.generated_by
             WHERE g.deleted_at IS NULL AND $scope
             ORDER BY g.generated_at DESC
             LIMIT :limit",
            $params
        );
    }

    /**
     * Paginated generation history using the same ownership scope as all().
     *
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(int $perPage = 25, int $offset = 0, bool $includeAll = false, ?int $userId = null): array
    {
        $params = [];
        $scope = '1 = 1';

        if (!$includeAll) {
            $scope = 'g.generated_by = :uid';
            $params['uid'] = $userId ?? 0;
        }

        $total = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM report_generations g WHERE g.deleted_at IS NULL AND $scope",
            $params
        );

        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            "SELECT g.*, COALESCE(g.generated_by_name, u.full_name, 'Deleted user') AS generated_by_name
             FROM report_generations g
             LEFT JOIN users u ON u.id = g.generated_by
             WHERE g.deleted_at IS NULL AND $scope
             ORDER BY g.generated_at DESC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findActive(int $id): ?array
    {
        return Database::fetchOne(
            "SELECT g.*, COALESCE(g.generated_by_name, u.full_name, 'Deleted user') AS generated_by_name
             FROM report_generations g
             LEFT JOIN users u ON u.id = g.generated_by
             WHERE g.id = :id AND g.deleted_at IS NULL",
            ['id' => $id]
        );
    }

    public function isOwnedBy(int $id, ?int $userId): bool
    {
        if ($userId === null || $userId <= 0) {
            return false;
        }

        $row = Database::fetchOne(
            'SELECT generated_by FROM report_generations WHERE id = :id AND deleted_at IS NULL',
            ['id' => $id]
        );

        return $row !== null && (int) ($row['generated_by'] ?? 0) === $userId;
    }

    public function softDelete(int $id, ?int $actorId, string $reason): int
    {
        $params = ['id' => $id, 'reason' => $reason];
        $sql = 'UPDATE report_generations
                SET deleted_at = NOW(6), delete_reason = :reason';

        if ($actorId !== null) {
            $sql .= ', deleted_by = :actor';
            $params['actor'] = $actorId;
        }

        $sql .= ' WHERE id = :id AND deleted_at IS NULL';

        return Database::execute($sql, $params);
    }
}
