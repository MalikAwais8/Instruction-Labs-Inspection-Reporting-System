<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

/**
 * Server-side share-recipient visibility.
 *
 * Recipients are chosen by role, never by an open user list:
 *   - nobody is offered the System Administrator (or the signed-in user);
 *   - IT Executive  -> IT Executives and Manager IT;
 *   - Manager IT    -> IT Executives, Director IT and Vice Chancellor;
 *   - Director IT   -> Manager IT, Director IT and Vice Chancellor;
 *   - Vice Chancellor -> Manager IT, Director IT and other Vice Chancellors;
 *   - System Administrator -> every non-administrator role.
 *
 * The same list powers both the type-ahead search and the POST validation, so
 * a crafted form cannot add a user who would never be offered in the UI.
 */
final class ReportRecipientService
{
    /** Role levels mirror roles.hierarchy_level; the highest one decides the rule. */
    private const ROLE_LEVELS = [
        'it_executive'         => 10,
        'manager_it'           => 20,
        'director_it'          => 30,
        'vice_chancellor'      => 35,
        'system_administrator' => 40,
    ];

    /** @var array<string,array<int,string>> */
    private const VISIBLE_ROLES = [
        'it_executive'         => ['it_executive', 'manager_it'],
        'manager_it'           => ['it_executive', 'director_it', 'vice_chancellor'],
        'director_it'          => ['manager_it', 'director_it', 'vice_chancellor'],
        'vice_chancellor'      => ['manager_it', 'director_it', 'vice_chancellor'],
        'system_administrator' => ['it_executive', 'manager_it', 'director_it', 'vice_chancellor'],
    ];

    /**
     * Users the signed-in account is allowed to share with.
     *
     * @param int $limit Maximum suggestions; 0 returns the whole allowed set
     *                   for POST validation.
     * @return array<int,array<string,mixed>>
     */
    public function visible(int $actorId, string $query = '', int $limit = 200): array
    {
        if ($actorId <= 0) {
            return [];
        }

        $roles = $this->roleCodes($actorId);
        $actorRole = null;
        $actorLevel = -1;
        foreach ($roles as $code) {
            $level = self::ROLE_LEVELS[$code] ?? -1;
            if ($level > $actorLevel) {
                $actorLevel = $level;
                $actorRole = $code;
            }
        }

        $allowed = $actorRole === null ? [] : (self::VISIBLE_ROLES[$actorRole] ?? []);
        if ($allowed === []) {
            return [];
        }

        $params = ['uid' => $actorId];
        $placeholders = [];
        foreach ($allowed as $index => $code) {
            $key = 'role_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $code;
        }

        $where = [
            "u.status = 'active'",
            'u.deleted_at IS NULL',
            'u.id <> :uid',
            'u.is_system_owner = 0',
            'r.code IN (' . implode(',', $placeholders) . ')',
            "NOT EXISTS (
                SELECT 1 FROM user_roles sr
                JOIN roles sr2 ON sr2.id = sr.role_id
                WHERE sr.user_id = u.id AND sr2.code = 'system_administrator'
             )",
        ];

        $search = trim($query);
        if ($search !== '') {
            $where[] = '(u.full_name LIKE :q OR u.email LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }

        $sql = 'SELECT u.id, u.full_name, u.email,
                        MAX(r.hierarchy_level) AS role_level,
                        GROUP_CONCAT(DISTINCT r.name ORDER BY r.hierarchy_level DESC SEPARATOR ", ") AS role_names
                 FROM users u
                 JOIN user_roles ur ON ur.user_id = u.id
                 JOIN roles r ON r.id = ur.role_id
                 WHERE ' . implode(' AND ', $where) . '
                 GROUP BY u.id, u.full_name, u.email
                 ORDER BY role_level ASC, u.full_name ASC';

        // Zero means no LIMIT: POST validation must see every allowed user,
        // while type-ahead calls pass a small bound for responsiveness.
        $bound = max(0, min(1000, $limit));
        if ($bound > 0) {
            $sql .= ' LIMIT :limit';
            $params['limit'] = $bound;
        }

        try {
            return Database::fetchAll($sql, $params);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array<int,int> */
    public function allowedIds(int $actorId): array
    {
        return array_values(array_map('intval', array_column($this->visible($actorId, '', 0), 'id')));
    }

    /** @return array<int,string> */
    private function roleCodes(int $userId): array
    {
        try {
            $rows = Database::fetchAll(
                'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :id',
                ['id' => $userId]
            );
        } catch (\Throwable $e) {
            return [];
        }

        return array_values(array_map('strval', array_column($rows, 'code')));
    }
}
