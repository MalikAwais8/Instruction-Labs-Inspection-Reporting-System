<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Append-only audit trail.
 */
final class AuditRepository
{
    /**
     * @param array<string,mixed> $data
     */
    public function log(array $data): int
    {
        $changes = $data['changes'] ?? null;

        if (is_array($changes)) {
            $changes = json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return Database::insert(
            'INSERT INTO audit_logs (actor_id, actor_name, actor_role, action, entity_type, entity_id, entity_label,
                severity, summary, changes, ip_address, user_agent, request_id, created_at)
             VALUES (:actor_id, :actor_name, :actor_role, :action, :entity_type, :entity_id, :entity_label,
                :severity, :summary, :changes, :ip_address, :user_agent, :request_id, NOW(6))',
            [
                'actor_id'     => $data['actor_id'] ?? null,
                'actor_name'   => $data['actor_name'] ?? null,
                'actor_role'   => $data['actor_role'] ?? null,
                'action'       => (string) ($data['action'] ?? 'unknown'),
                'entity_type'  => $data['entity_type'] ?? null,
                'entity_id'    => isset($data['entity_id']) ? (string) $data['entity_id'] : null,
                'entity_label' => $data['entity_label'] ?? null,
                'severity'     => (string) ($data['severity'] ?? 'info'),
                'summary'      => $data['summary'] ?? null,
                'changes'      => $changes,
                'ip_address'   => $data['ip_address'] ?? null,
                'user_agent'   => $data['user_agent'] ?? null,
                'request_id'   => $data['request_id'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(array $filters, int $perPage, int $offset): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['actor_id'])) {
            $where[] = 'actor_id = :actor_id';
            $params['actor_id'] = (int) $filters['actor_id'];
        }

        if (!empty($filters['action'])) {
            $where[] = 'action LIKE :action';
            $params['action'] = $filters['action'] . '%';
        }

        if (!empty($filters['entity_type'])) {
            $where[] = 'entity_type = :entity_type';
            $params['entity_type'] = $filters['entity_type'];
        }

        if (isset($filters['entity_id']) && $filters['entity_id'] !== '' && $filters['entity_id'] !== null) {
            $where[] = 'entity_id = :entity_id';
            $params['entity_id'] = (string) $filters['entity_id'];
        }

        if (!empty($filters['severity'])) {
            $where[] = 'severity = :severity';
            $params['severity'] = $filters['severity'];
        }

        if (!empty($filters['search'])) {
            $where[] = '(summary LIKE :search OR actor_name LIKE :search OR entity_label LIKE :search OR action LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['from'])) {
            $where[] = 'created_at >= :from';
            $params['from'] = $filters['from'] . ' 00:00:00';
        }

        if (!empty($filters['to'])) {
            $where[] = 'created_at <= :to';
            $params['to'] = $filters['to'] . ' 23:59:59';
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM audit_logs WHERE ' . $clause, $params);

        $items = Database::fetchAll(
            'SELECT id, actor_id, actor_name, action, entity_type, entity_id, entity_label, severity, summary, ip_address, created_at
             FROM audit_logs WHERE ' . $clause . ' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset',
            array_merge($params, ['limit' => $perPage, 'offset' => $offset])
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM audit_logs WHERE id = :id', ['id' => $id]);
    }

    public function countSince(string $since): int
    {
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM audit_logs WHERE created_at >= :since',
            ['since' => $since]
        );
    }

    /**
     * Delete audit entries older than the given number of days.
     *
     * A zero day count deliberately means "all entries" and is only exposed
     * to system administrators after confirmation and password re-check.
     */
    public function purge(int $days): int
    {
        if ($days <= 0) {
            return Database::execute('DELETE FROM audit_logs');
        }

        return Database::execute(
            'DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(6), INTERVAL :days DAY)',
            ['days' => $days]
        );
    }
}
