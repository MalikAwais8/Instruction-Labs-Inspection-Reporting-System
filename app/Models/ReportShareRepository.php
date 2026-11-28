<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

final class ReportShareRepository
{
    public function create(array $data): int
    {
        $year = gmdate('Y');
        $seq = (int) Database::fetchValue(
            'SELECT COALESCE(MAX(CAST(SUBSTRING(reference_code, 10) AS UNSIGNED)), 0) + 1 FROM report_shares WHERE reference_code LIKE :pat',
            ['pat' => 'RSH-' . $year . '-%']
        );
        $ref = sprintf('RSH-%s-%05d', $year, $seq);

        return Database::transaction(function () use ($data, $ref) {
            $id = Database::insert(
                'INSERT INTO report_shares
                    (reference_code, report_generation_id, report_type, title, description, filters, access_mode, expires_at, revoked_at, created_by, created_by_name, created_at, view_count)
                 VALUES
                    (:reference_code, :report_generation_id, :report_type, :title, :description, :filters, :access_mode, :expires_at, NULL, :created_by, :created_by_name, NOW(6), 0)',
                [
                    'reference_code'      => $ref,
                    'report_generation_id' => !empty($data['report_generation_id']) ? (int) $data['report_generation_id'] : null,
                    'report_type'         => (string) ($data['report_type'] ?? 'weekly'),
                    'title'               => (string) ($data['title'] ?? 'Report Share'),
                    'description'         => $data['description'] ?? null,
                    'filters'             => json_encode($data['filters'] ?? []),
                    'access_mode'         => (string) ($data['access_mode'] ?? 'authenticated'),
                    'expires_at'          => $data['expires_at'] ?? null,
                    'created_by'          => !empty($data['shared_by']) ? (int) $data['shared_by'] : null,
                    'created_by_name'     => $data['shared_by_name'] ?? null,
                ]
            );

            $recipients = $data['recipients'] ?? [];
            if (is_array($recipients)) {
                foreach ($recipients as $rid) {
                    $uid = (int) $rid;
                    if ($uid <= 0) {
                        continue;
                    }
                    Database::insert(
                        'INSERT INTO report_share_recipients (report_share_id, user_id, email, recipient_name, can_download, created_at)
                         VALUES (:share_id, :user_id, NULL, NULL, 1, NOW(6))',
                        ['share_id' => $id, 'user_id' => $uid]
                    );
                }
            }

            return $id;
        });
    }

    /**
     * Active shares visible to the signed-in user. Managers see everything;
     * everyone else sees only shares they created or receive.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(int $limit = 50, bool $includeAll = false, ?int $userId = null): array
    {
        $params = ['limit' => max(1, $limit)];

        if ($includeAll) {
            $scope = '1 = 1';
        } elseif ($userId === null || $userId <= 0) {
            $scope = '1 = 0';
        } else {
            $scope = '(s.created_by = :uid OR EXISTS (
                SELECT 1 FROM report_share_recipients sr
                WHERE sr.report_share_id = s.id AND sr.user_id = :uid
            ))';
            $params['uid'] = $userId;
        }

        return Database::fetchAll(
            "SELECT s.*, COALESCE(s.created_by_name, u.full_name, 'Deleted user') AS shared_by_name,
                    GROUP_CONCAT(COALESCE(ru.full_name, r.email, CONCAT('User #', r.user_id)) ORDER BY ru.full_name SEPARATOR ', ') AS recipients
             FROM report_shares s
             LEFT JOIN users u ON u.id = s.created_by
             LEFT JOIN report_share_recipients r ON r.report_share_id = s.id
             LEFT JOIN users ru ON ru.id = r.user_id
             LEFT JOIN report_generations g ON g.id = s.report_generation_id
             WHERE s.deleted_at IS NULL
               AND (g.id IS NULL OR g.deleted_at IS NULL)
               AND $scope
             GROUP BY s.id
             ORDER BY s.created_at DESC
             LIMIT :limit",
            $params
        );
    }

    /**
     * Paginated active shares using the same visibility scope as all().
     *
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(int $perPage = 25, int $offset = 0, bool $includeAll = false, ?int $userId = null): array
    {
        $params = [];

        if ($includeAll) {
            $scope = '1 = 1';
        } elseif ($userId === null || $userId <= 0) {
            $scope = '1 = 0';
        } else {
            $scope = '(s.created_by = :uid OR EXISTS (
                SELECT 1 FROM report_share_recipients sr
                WHERE sr.report_share_id = s.id AND sr.user_id = :uid
            ))';
            $params['uid'] = $userId;
        }

        $sharedWhere = "s.deleted_at IS NULL
                AND (g.id IS NULL OR g.deleted_at IS NULL)
                AND $scope";

        $total = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM (
                SELECT s.id
                FROM report_shares s
                LEFT JOIN report_generations g ON g.id = s.report_generation_id
                WHERE $sharedWhere
                GROUP BY s.id
            ) report_rows",
            $params
        );

        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            "SELECT s.*, COALESCE(s.created_by_name, u.full_name, 'Deleted user') AS shared_by_name,
                    GROUP_CONCAT(COALESCE(ru.full_name, r.email, CONCAT('User #', r.user_id)) ORDER BY ru.full_name SEPARATOR ', ') AS recipients
             FROM report_shares s
             LEFT JOIN users u ON u.id = s.created_by
             LEFT JOIN report_share_recipients r ON r.report_share_id = s.id
             LEFT JOIN users ru ON ru.id = r.user_id
             LEFT JOIN report_generations g ON g.id = s.report_generation_id
             WHERE $sharedWhere
             GROUP BY s.id
             ORDER BY s.created_at DESC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Paginated variant of receivedFromCreatorRole().
     *
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginateReceivedFromCreatorRole(
        int $userId,
        string $roleCode,
        int $perPage = 25,
        int $offset = 0
    ): array {
        if ($userId <= 0 || trim($roleCode) === '') {
            return ['items' => [], 'total' => 0];
        }

        $params = ['uid' => $userId, 'role' => $roleCode];
        $where = "rr.code = :role
              AND sr.user_id = :uid
              AND s.deleted_at IS NULL
              AND s.revoked_at IS NULL
              AND (s.expires_at IS NULL OR s.expires_at > NOW())
              AND (g.id IS NULL OR g.deleted_at IS NULL)";

        $total = (int) Database::fetchValue(
            "SELECT COUNT(*) FROM (
                SELECT s.id
                  FROM report_shares s
                  INNER JOIN report_share_recipients sr ON sr.report_share_id = s.id
                  INNER JOIN user_roles ur ON ur.user_id = s.created_by
                  INNER JOIN roles rr ON rr.id = ur.role_id
                  LEFT JOIN report_generations g ON g.id = s.report_generation_id
                 WHERE $where
                 GROUP BY s.id
             ) report_rows",
            $params
        );

        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            "SELECT s.*, COALESCE(s.created_by_name, u.full_name, 'Deleted user') AS shared_by_name,
                    GROUP_CONCAT(COALESCE(ru.full_name, r.email, CONCAT('User #', r.user_id)) ORDER BY ru.full_name SEPARATOR ', ') AS recipients
             FROM report_shares s
             INNER JOIN report_share_recipients sr ON sr.report_share_id = s.id AND sr.user_id = :uid
             INNER JOIN user_roles ur ON ur.user_id = s.created_by
             INNER JOIN roles rr ON rr.id = ur.role_id
             LEFT JOIN users u ON u.id = s.created_by
             LEFT JOIN report_share_recipients r ON r.report_share_id = s.id
             LEFT JOIN users ru ON ru.id = r.user_id
             LEFT JOIN report_generations g ON g.id = s.report_generation_id
            WHERE $where
            GROUP BY s.id
            ORDER BY s.created_at DESC
            LIMIT $perPage OFFSET $offset",
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Active, unexpired shares received from accounts holding a given role.
     *
     * Used by leadership screens so Director IT and Vice Chancellor only see Manager IT shares.
     * Creator ownership is deliberately excluded: these are inbound shares.
     *
     * @return array<int,array<string,mixed>>
     */
    public function receivedFromCreatorRole(int $userId, string $roleCode, int $limit = 50): array
    {
        if ($userId <= 0 || trim($roleCode) === '') {
            return [];
        }

        return Database::fetchAll(
            "SELECT s.*, COALESCE(s.created_by_name, u.full_name, 'Deleted user') AS shared_by_name,
                    GROUP_CONCAT(COALESCE(ru.full_name, r.email, CONCAT('User #', r.user_id)) ORDER BY ru.full_name SEPARATOR ', ') AS recipients
             FROM report_shares s
             INNER JOIN report_share_recipients sr ON sr.report_share_id = s.id AND sr.user_id = :uid
             INNER JOIN user_roles ur ON ur.user_id = s.created_by
             INNER JOIN roles rr ON rr.id = ur.role_id
             LEFT JOIN users u ON u.id = s.created_by
             LEFT JOIN report_share_recipients r ON r.report_share_id = s.id
             LEFT JOIN users ru ON ru.id = r.user_id
             LEFT JOIN report_generations g ON g.id = s.report_generation_id
            WHERE rr.code = :role
              AND s.deleted_at IS NULL
              AND s.revoked_at IS NULL
              AND (s.expires_at IS NULL OR s.expires_at > NOW())
              AND (g.id IS NULL OR g.deleted_at IS NULL)
            GROUP BY s.id
            ORDER BY s.created_at DESC
            LIMIT :limit",
            [
                'uid'   => $userId,
                'role'  => $roleCode,
                'limit' => max(1, $limit),
            ]
        );
    }

    /**
     * An active share whose source generated report has not been deleted.
     *
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne(
            "SELECT s.*, COALESCE(s.created_by_name, u.full_name, 'Deleted user') AS shared_by_name,
                    g.filters AS generation_filters, g.deleted_at AS generation_deleted_at
             FROM report_shares s
             LEFT JOIN users u ON u.id = s.created_by
             LEFT JOIN report_generations g ON g.id = s.report_generation_id
             WHERE s.id = :id
               AND s.deleted_at IS NULL
               AND (g.id IS NULL OR g.deleted_at IS NULL)",
            ['id' => $id]
        );
    }

    public function isOwnedBy(int $id, ?int $userId): bool
    {
        if ($userId === null || $userId <= 0) {
            return false;
        }

        $row = Database::fetchOne(
            'SELECT created_by FROM report_shares WHERE id = :id AND deleted_at IS NULL',
            ['id' => $id]
        );

        return $row !== null && (int) ($row['created_by'] ?? 0) === $userId;
    }

    public function recipients(int $shareId): array
    {
        return Database::fetchAll(
            'SELECT r.*, u.full_name, u.email AS user_email
             FROM report_share_recipients r
             LEFT JOIN users u ON u.id = r.user_id
             WHERE r.report_share_id = :id
             ORDER BY r.id ASC',
            ['id' => $shareId]
        );
    }

    public function canAccess(int $shareId, ?int $userId): bool
    {
        $share = $this->find($shareId);
        if ($share === null) {
            return false;
        }
        if (!empty($share['revoked_at'])) {
            return false;
        }
        if (!empty($share['expires_at']) && strtotime((string) $share['expires_at']) <= time()) {
            return false;
        }
        if ($userId === null || $userId <= 0) {
            return false;
        }
        if ((int) $share['created_by'] === $userId) {
            return true;
        }
        $row = Database::fetchOne(
            'SELECT id FROM report_share_recipients WHERE report_share_id = :sid AND user_id = :uid LIMIT 1',
            ['sid' => $shareId, 'uid' => $userId]
        );
        return $row !== null;
    }

    public function recordView(int $shareId): void
    {
        Database::execute('UPDATE report_shares SET view_count = view_count + 1 WHERE id = :id', ['id' => $shareId]);
    }

    public function revoke(int $id, ?int $userId = null): void
    {
        $params = ['id' => $id];
        $sql = 'UPDATE report_shares SET revoked_at = NOW(6)';
        if ($userId) {
            $sql .= ', revoked_by = :revoked_by';
            $params['revoked_by'] = $userId;
        }
        $sql .= ' WHERE id = :id';
        Database::execute($sql, $params);
    }

    /**
     * Hide a share without destroying its audit/history record.
     */
    public function softDelete(int $id, ?int $actorId, string $reason): int
    {
        $params = ['id' => $id, 'reason' => $reason];
        $sql = 'UPDATE report_shares
                SET deleted_at = NOW(6),
                    delete_reason = :reason,
                    revoked_at = COALESCE(revoked_at, NOW(6)),
                    revoke_reason = COALESCE(revoke_reason, :reason)';

        if ($actorId !== null) {
            $sql .= ', deleted_by = :actor, revoked_by = COALESCE(revoked_by, :actor)';
            $params['actor'] = $actorId;
        }

        $sql .= ' WHERE id = :id AND deleted_at IS NULL';

        return Database::execute($sql, $params);
    }

    /**
     * Hide every share created from one generated report.
     */
    public function softDeleteForGeneration(int $generationId, ?int $actorId, string $reason): int
    {
        $params = ['generation_id' => $generationId, 'reason' => $reason];
        $sql = 'UPDATE report_shares
                SET deleted_at = NOW(6),
                    delete_reason = :reason,
                    revoked_at = COALESCE(revoked_at, NOW(6)),
                    revoke_reason = COALESCE(revoke_reason, :reason)';

        if ($actorId !== null) {
            $sql .= ', deleted_by = :actor, revoked_by = COALESCE(revoked_by, :actor)';
            $params['actor'] = $actorId;
        }

        $sql .= ' WHERE report_generation_id = :generation_id AND deleted_at IS NULL';

        return Database::execute($sql, $params);
    }
}
