<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

final class DamageRepository
{
    public function create(array $data): int
    {
        $year = gmdate('Y');
        $seq = (int) Database::fetchValue('SELECT COALESCE(MAX(CAST(SUBSTRING(reference_number, 10) AS UNSIGNED)), 0) + 1 FROM damage_reports WHERE reference_number LIKE :pat', ['pat' => 'DMG-' . $year . '-%']);
        $ref = sprintf('DMG-%s-%05d', $year, $seq);

        $id = Database::insert(
            'INSERT INTO damage_reports (reference_number, inspection_id, inspection_answer_id, block_id, lab_id, checklist_item_id, item_prompt_snapshot, title, description, severity, status, reported_by, reported_at, created_at, updated_at)
             VALUES (:reference_number, :inspection_id, :inspection_answer_id, :block_id, :lab_id, :checklist_item_id, :item_prompt_snapshot, :title, :description, :severity, \'reported\', :reported_by, :reported_at, NOW(6), NOW(6))',
            [
                'reference_number'     => $ref,
                'inspection_id'        => $data['inspection_id'] ?? null,
                'inspection_answer_id' => $data['inspection_answer_id'] ?? null,
                'block_id'             => (int) ($data['block_id'] ?? 0),
                'lab_id'               => (int) ($data['lab_id'] ?? 0),
                'checklist_item_id'    => $data['checklist_item_id'] ?? null,
                'item_prompt_snapshot' => $data['item_prompt_snapshot'] ?? null,
                'title'                => (string) ($data['title'] ?? 'Damage report'),
                'description'          => (string) ($data['description'] ?? ''),
                'severity'             => (string) ($data['severity'] ?? 'medium'),
                'reported_by'          => (int) ($data['reported_by'] ?? 0),
                'reported_at'          => $data['reported_at'] ?? gmdate('Y-m-d H:i:s.u'),
            ]
        );

        Database::insert(
            'INSERT INTO damage_status_history (damage_report_id, from_status, to_status, note, changed_by, changed_at, created_at)
             VALUES (:did, NULL, \'reported\', \'Reported\', :changed_by, NOW(6), NOW(6))',
            ['did' => $id, 'changed_by' => (int) ($data['reported_by'] ?? 0)]
        );

        return $id;
    }

    public function paginate(array $filters = [], int $perPage = 25, int $offset = 0): array
    {
        $filters = $filters ?? [];
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['status'])) {
            if ((string) $filters['status'] === 'open') {
                $where[] = "d.status IN ('reported','under_review','in_progress')";
            } else {
                $where[] = 'd.status = :status';
                $params['status'] = $filters['status'];
            }
        }
        if (!empty($filters['severity'])) {
            $where[] = 'd.severity = :severity';
            $params['severity'] = $filters['severity'];
        }
        if (!empty($filters['lab_id'])) {
            $where[] = 'd.lab_id = :lab_id';
            $params['lab_id'] = (int) $filters['lab_id'];
        }
        if (!empty($filters['reported_by'])) {
            $where[] = 'd.reported_by = :reported_by';
            $params['reported_by'] = (int) $filters['reported_by'];
        }

        $clause = implode(' AND ', $where);
        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM damage_reports d WHERE ' . $clause, $params);
        $perPage = (int) $perPage;
        $offset = (int) $offset;
        $items = Database::fetchAll(
            'SELECT d.*, l.code AS lab_code, b.code AS block_code, u.full_name AS reporter
             FROM damage_reports d
             JOIN labs l ON l.id = d.lab_id
             JOIN blocks b ON b.id = d.block_id
             JOIN users u ON u.id = d.reported_by
             WHERE ' . $clause . '
             ORDER BY d.reported_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    public function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT d.*, l.code AS lab_code, l.name AS lab_name, b.code AS block_code, b.name AS block_name, u.full_name AS reporter
             FROM damage_reports d
             JOIN labs l ON l.id = d.lab_id
             JOIN blocks b ON b.id = d.block_id
             JOIN users u ON u.id = d.reported_by
             WHERE d.id = :id',
            ['id' => $id]
        );
    }

    public function history(int $damageId): array
    {
        return Database::fetchAll(
            'SELECT h.*, u.full_name AS changed_by_name
             FROM damage_status_history h
             JOIN users u ON u.id = h.changed_by
             WHERE h.damage_report_id = :id
             ORDER BY h.changed_at ASC',
            ['id' => $damageId]
        );
    }

    /**
     * @param array{stored_name:string,original_name:string,mime_type:string,bytes:int,uploaded_by:int} $data
     */
    public function addAttachment(int $damageId, array $data): int
    {
        return Database::insert(
            'INSERT INTO damage_attachments (damage_report_id, stored_name, original_name, mime_type, byte_size, uploaded_by, created_at)
             VALUES (:damage_report_id, :stored_name, :original_name, :mime_type, :byte_size, :uploaded_by, NOW(6))',
            [
                'damage_report_id' => $damageId,
                'stored_name'      => (string) $data['stored_name'],
                'original_name'    => (string) $data['original_name'],
                'mime_type'        => (string) $data['mime_type'],
                'byte_size'        => (int) $data['bytes'],
                'uploaded_by'      => (int) $data['uploaded_by'],
            ]
        );
    }

    public function attachments(int $damageId): array
    {
        return Database::fetchAll(
            'SELECT a.*, u.full_name AS uploaded_by_name
             FROM damage_attachments a
             JOIN users u ON u.id = a.uploaded_by
             WHERE a.damage_report_id = :id
             ORDER BY a.created_at ASC, a.id ASC',
            ['id' => $damageId]
        );
    }

    public function findAttachment(int $attachmentId, int $damageId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM damage_attachments WHERE id = :id AND damage_report_id = :damage_id',
            ['id' => $attachmentId, 'damage_id' => $damageId]
        );
    }

    public function updateStatus(int $id, string $status, int $userId, ?string $note = null): void
    {
        $current = Database::fetchOne('SELECT status FROM damage_reports WHERE id = :id', ['id' => $id]);
        if ($current === null) {
            return;
        }

        $sets = ['status = :status', 'updated_at = NOW(6)'];
        $params = ['id' => $id, 'status' => $status];

        if ($status === 'resolved') {
            $sets[] = 'resolved_by = :resolved_by';
            $sets[] = 'resolved_at = NOW(6)';
            $params['resolved_by'] = $userId;
        }
        if ($status === 'closed') {
            $sets[] = 'closed_by = :closed_by';
            $sets[] = 'closed_at = NOW(6)';
            $params['closed_by'] = $userId;
        }

        Database::execute('UPDATE damage_reports SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
        Database::insert(
            'INSERT INTO damage_status_history (damage_report_id, from_status, to_status, note, changed_by, changed_at, created_at)
             VALUES (:did, :from_status, :to_status, :note, :changed_by, NOW(6), NOW(6))',
            [
                'did'         => $id,
                'from_status' => $current['status'],
                'to_status'   => $status,
                'note'        => $note,
                'changed_by'  => $userId,
            ]
        );
    }

    public function all(int $limit = 100): array
    {
        return Database::fetchAll(
            'SELECT d.*, l.code AS lab_code, b.code AS block_code, u.full_name AS reporter
             FROM damage_reports d
             JOIN labs l ON l.id = d.lab_id
             JOIN blocks b ON b.id = d.block_id
             JOIN users u ON u.id = d.reported_by
             ORDER BY d.reported_at DESC
             LIMIT ' . (int) $limit
        );
    }
}
