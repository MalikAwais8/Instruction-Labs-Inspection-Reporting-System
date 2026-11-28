<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Data access for user accounts.
 */
final class UserRepository
{
    private const COLUMNS = 'id, uuid, full_name, email, email_normalized, employee_code, phone, designation,
        password_hash, password_changed_at, must_change_password, status, is_system_owner, timezone, language,
        failed_login_count, locked_until, last_login_at, last_login_ip, last_activity_at, email_verified_at,
        external_id, auth_provider, note, created_by, created_at, updated_at, deleted_at';

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE id = :id AND deleted_at IS NULL',
            ['id' => $id]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByUuid(string $uuid): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE uuid = :uuid AND deleted_at IS NULL',
            ['uuid' => $uuid]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $normalized = self::normalizeEmail($email);

        return Database::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE email_normalized = :email AND deleted_at IS NULL',
            ['email' => $normalized]
        );
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $uuid = $data['uuid'] ?? self::uuid();
        $email = self::normalizeEmail((string) ($data['email'] ?? ''));

        return Database::insert(
            'INSERT INTO users (uuid, full_name, email, email_normalized, employee_code, phone, designation,
                password_hash, password_changed_at, must_change_password, status, is_system_owner, timezone,
                language, email_verified_at, auth_provider, note, created_by, created_at, updated_at)
             VALUES (:uuid, :full_name, :email, :email_normalized, :employee_code, :phone, :designation,
                :password_hash, :password_changed_at, :must_change_password, :status, :is_system_owner, :timezone,
                :language, :email_verified_at, :auth_provider, :note, :created_by, NOW(6), NOW(6))',
            [
                'uuid'                 => $uuid,
                'full_name'            => (string) ($data['full_name'] ?? ''),
                'email'                => $email,
                'email_normalized'     => $email,
                'employee_code'        => $data['employee_code'] ?? null,
                'phone'                => $data['phone'] ?? null,
                'designation'          => $data['designation'] ?? null,
                'password_hash'        => (string) ($data['password_hash'] ?? ''),
                'password_changed_at'  => $data['password_changed_at'] ?? null,
                'must_change_password' => (int) ($data['must_change_password'] ?? 0),
                'status'               => (string) ($data['status'] ?? 'active'),
                'is_system_owner'      => (int) ($data['is_system_owner'] ?? 0),
                'timezone'             => $data['timezone'] ?? null,
                'language'             => (string) ($data['language'] ?? 'en'),
                'email_verified_at'    => $data['email_verified_at'] ?? null,
                'auth_provider'        => (string) ($data['auth_provider'] ?? 'local'),
                'note'                 => $data['note'] ?? null,
                'created_by'           => $data['created_by'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $allowed = [
            'full_name', 'email', 'employee_code', 'phone', 'designation', 'password_hash',
            'password_changed_at', 'must_change_password', 'status', 'is_system_owner', 'timezone',
            'language', 'email_verified_at', 'note', 'locked_until', 'failed_login_count',
            'last_login_at', 'last_login_ip', 'last_activity_at', 'deleted_at',
        ];

        $sets = [];
        $params = ['id' => $id];

        foreach ($data as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }

            if ($column === 'email') {
                $value = self::normalizeEmail((string) $value);
                $sets[] = 'email_normalized = :email_normalized';
                $params['email_normalized'] = $value;
            }

            $sets[] = $column . ' = :' . $column;
            $params[$column] = is_bool($value) ? (int) $value : $value;
        }

        if ($sets === []) {
            return;
        }

        $sets[] = 'updated_at = NOW(6)';

        Database::execute(
            'UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $params
        );
    }

    public function archive(int $id): void
    {
        Database::execute(
            "UPDATE users SET deleted_at = NOW(6), status = 'inactive', updated_at = NOW(6) WHERE id = :id AND deleted_at IS NULL",
            ['id' => $id]
        );
    }

    public function restore(int $id): void
    {
        Database::execute(
            "UPDATE users SET deleted_at = NULL, status = 'active', updated_at = NOW(6) WHERE id = :id AND deleted_at IS NOT NULL",
            ['id' => $id]
        );
    }

    public function hardDelete(int $id): void
    {
        Database::execute('DELETE FROM users WHERE id = :id', ['id' => $id]);
    }

    public function countActiveOwners(): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM users WHERE is_system_owner = 1 AND status = 'active' AND deleted_at IS NULL"
        );
    }

    public function countActive(): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM users WHERE status = 'active' AND deleted_at IS NULL"
        );
    }

    public function countAll(): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL');
    }

    /**
     * Active accounts for pickers and filters.
     *
     * @return array<int,array<string,mixed>>
     */
    public function allActive(?string $roleCode = null): array
    {
        $sql = "SELECT id, full_name, email, status, is_system_owner FROM users
                WHERE status = 'active' AND deleted_at IS NULL";
        $params = [];

        if ($roleCode !== null && $roleCode !== '') {
            $sql .= ' AND EXISTS (
                        SELECT 1 FROM user_roles ur
                        JOIN roles r ON r.id = ur.role_id
                        WHERE ur.user_id = users.id AND r.code = :role_code
                      )';
            $params['role_code'] = $roleCode;
        }

        $sql .= ' ORDER BY full_name ASC';

        return Database::fetchAll($sql, $params);
    }

    /**
     * Active IT Executive accounts for manager-facing inspector filters.
     *
     * A user who also holds a higher role (Manager IT, Director IT, Vice Chancellor or
     * System Administrator) is not an inspector for this picker, and the
     * signed-in manager must not see their own account in the list.
     *
     * @return array<int,array<string,mixed>>
     */
    public function executivePickers(int $excludeUserId = 0): array
    {
        return Database::fetchAll(
            "SELECT u.id, u.full_name
               FROM users u
              WHERE u.deleted_at IS NULL
                AND u.status = 'active'
                AND u.id <> :exclude_id
                AND EXISTS (
                    SELECT 1 FROM user_roles ur
                    JOIN roles r ON r.id = ur.role_id
                    WHERE ur.user_id = u.id AND r.code = 'it_executive'
                )
                AND NOT EXISTS (
                    SELECT 1 FROM user_roles ur
                    JOIN roles r ON r.id = ur.role_id
                    WHERE ur.user_id = u.id
                      AND r.code IN ('manager_it','director_it','vice_chancellor','system_administrator')
                )
              ORDER BY u.full_name ASC",
            ['exclude_id' => $excludeUserId]
        );
    }

    /**
     * Paginated user register.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(array $filters, int $perPage, int $offset): array
    {
        $where = ['u.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['search'])) {
            $where[] = '(u.full_name LIKE :search OR u.email LIKE :search OR u.employee_code LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['status'])) {
            $where[] = 'u.status = :status';
            $params['status'] = $filters['status'];
        }

        if (!empty($filters['role_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM user_roles ur WHERE ur.user_id = u.id AND ur.role_id = :role_id)';
            $params['role_id'] = (int) $filters['role_id'];
        }

        if (!empty($filters['role_code'])) {
            $where[] = 'EXISTS (SELECT 1 FROM user_roles ur
                         JOIN roles r ON r.id = ur.role_id
                         WHERE ur.user_id = u.id AND r.code = :role_code)';
            $params['role_code'] = (string) $filters['role_code'];
        }

        if (array_key_exists('allowed_ids', $filters) && is_array($filters['allowed_ids'])) {
            $where[] = self::idListPredicate($filters['allowed_ids'], 'u.id', 'visible_id_', $params);
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM users u WHERE ' . $clause,
            $params
        );

        $items = Database::fetchAll(
            'SELECT u.id, u.uuid, u.full_name, u.email, u.employee_code, u.status, u.is_system_owner,
                    u.last_login_at, u.created_at,
                    (SELECT GROUP_CONCAT(r.code ORDER BY r.code SEPARATOR ",") FROM user_roles ur
                        JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_codes
             FROM users u WHERE ' . $clause . '
             ORDER BY u.full_name ASC
             LIMIT :limit OFFSET :offset',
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

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
