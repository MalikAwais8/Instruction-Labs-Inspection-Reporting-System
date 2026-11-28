<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

final class ScheduleRepository
{
    public function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM inspection_schedules WHERE id = :id',
            ['id' => $id]
        );
    }

    public function allActive(): array
    {
        return Database::fetchAll(
            'SELECT * FROM inspection_schedules WHERE is_active = 1 ORDER BY id DESC'
        );
    }

    public function all(): array
    {
        return Database::fetchAll(
            'SELECT * FROM inspection_schedules ORDER BY id DESC'
        );
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(int $perPage = 25, int $offset = 0): array
    {
        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM inspection_schedules');
        $perPage = max(1, $perPage);
        $offset = max(0, $offset);
        $items = Database::fetchAll(
            'SELECT * FROM inspection_schedules ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset
        );

        return ['items' => $items, 'total' => $total];
    }

    public function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO inspection_schedules (name, description, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, notes, created_by, created_at, updated_at)
             VALUES (:name, :description, :template_id, :timezone, :cycle_type, :generation_weeks, :active_from, :active_to, :is_active, :notes, :created_by, NOW(6), NOW(6))',
            [
                'name'        => (string) ($data['name'] ?? ''),
                'description' => $data['description'] ?? null,
                'template_id' => (int) ($data['template_id'] ?? 0),
                'timezone'    => (string) ($data['timezone'] ?? 'Asia/Karachi'),
                'cycle_type'       => (string) ($data['cycle_type'] ?? 'weekly_fixed'),
                'generation_weeks' => max(1, min(4, (int) ($data['generation_weeks'] ?? 1))),
                'active_from'      => $data['active_from'] ?? gmdate('Y-m-d'),
                'active_to'   => $data['active_to'] ?? null,
                'is_active'   => (int) ($data['is_active'] ?? 1),
                'notes'       => $data['notes'] ?? null,
                'created_by'  => $data['created_by'] ?? null,
            ]
        );
    }

    public function update(int $id, array $data): void
    {
        $allowed = ['name', 'description', 'template_id', 'timezone', 'cycle_type', 'generation_weeks', 'active_from', 'active_to', 'is_active', 'notes'];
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
        Database::execute('UPDATE inspection_schedules SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
    }

    public function slots(int $scheduleId): array
    {
        return Database::fetchAll(
            'SELECT * FROM schedule_slots WHERE schedule_id = :id ORDER BY slot_no ASC, weekday ASC',
            ['id' => $scheduleId]
        );
    }

    public function createSlot(array $data): int
    {
        return Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule_id, :slot_no, :weekday, :label, :opens_at, :due_at, :sort_order, :is_active, NOW(6), NOW(6))',
            [
                'schedule_id' => (int) ($data['schedule_id'] ?? 0),
                'slot_no'     => (int) ($data['slot_no'] ?? 1),
                'weekday'     => (int) ($data['weekday'] ?? 1),
                'label'       => (string) ($data['label'] ?? ''),
                'opens_at'    => $data['opens_at'] ?? ((string) config('app.business_hours.opens') . ':00'),
                'due_at'      => $data['due_at'] ?? ((string) config('app.business_hours.due') . ':00'),
                'sort_order'  => (int) ($data['sort_order'] ?? 0),
                'is_active'   => (int) ($data['is_active'] ?? 1),
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateSlot(int $slotId, array $data): void
    {
        $allowed = ['slot_no', 'weekday', 'label', 'opens_at', 'due_at', 'sort_order'];
        $sets = [];
        $params = ['id' => $slotId];

        foreach ($data as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }
            $sets[] = $column . ' = :' . $column;
            $params[$column] = $value;
        }

        if ($sets === []) {
            return;
        }

        $sets[] = 'updated_at = NOW(6)';
        Database::execute('UPDATE schedule_slots SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
    }

    /**
     * Find another slot that would clash with the (schedule, slot_no, weekday)
     * unique key. Pass an existing slot ID when editing to exclude itself.
     */
    public function findSlotConflict(int $scheduleId, int $slotNo, int $weekday, ?int $excludeSlotId = null): ?array
    {
        $sql = 'SELECT id FROM schedule_slots
                WHERE schedule_id = :schedule_id AND slot_no = :slot_no AND weekday = :weekday';
        $params = [
            'schedule_id' => $scheduleId,
            'slot_no'     => $slotNo,
            'weekday'     => $weekday,
        ];

        if ($excludeSlotId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeSlotId;
        }

        return Database::fetchOne($sql . ' LIMIT 1', $params);
    }

    public function labs(int $scheduleId): array
    {
        return Database::fetchAll(
            'SELECT sl.*, l.code, l.name, b.name AS block_name, u.full_name AS exec_name
             FROM schedule_labs sl
             JOIN labs l ON l.id = sl.lab_id
             JOIN blocks b ON b.id = l.block_id
             LEFT JOIN users u ON u.id = sl.assigned_exec_id
             WHERE sl.schedule_id = :id
             ORDER BY l.code ASC',
            ['id' => $scheduleId]
        );
    }

    public function addLab(array $data): int
    {
        return Database::insert(
            'INSERT IGNORE INTO schedule_labs (schedule_id, lab_id, assigned_exec_id, is_active, created_at, updated_at)
             VALUES (:schedule_id, :lab_id, :assigned_exec_id, 1, NOW(6), NOW(6))',
            [
                'schedule_id'      => (int) ($data['schedule_id'] ?? 0),
                'lab_id'           => (int) ($data['lab_id'] ?? 0),
                'assigned_exec_id' => $data['assigned_exec_id'] ? (int) $data['assigned_exec_id'] : null,
            ]
        );
    }

    /**
     * Find an existing schedule/lab link so bulk add can skip duplicates.
     */
    public function findScheduleLabByLab(int $scheduleId, int $labId): ?array
    {
        return Database::fetchOne(
            'SELECT id FROM schedule_labs WHERE schedule_id = :schedule_id AND lab_id = :lab_id LIMIT 1',
            ['schedule_id' => $scheduleId, 'lab_id' => $labId]
        );
    }

    public function removeLab(int $id): void
    {
        Database::execute('DELETE FROM schedule_labs WHERE id = :id', ['id' => $id]);
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM inspection_schedules WHERE id = :id', ['id' => $id]);
    }

    public function deleteSlot(int $slotId): void
    {
        Database::execute('DELETE FROM schedule_slots WHERE id = :id', ['id' => $slotId]);
    }

    public function findSlot(int $slotId): ?array
    {
        return Database::fetchOne('SELECT * FROM schedule_slots WHERE id = :id', ['id' => $slotId]);
    }

    public function findScheduleLab(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM schedule_labs WHERE id = :id', ['id' => $id]);
    }

    public function setSlotActive(int $slotId, bool $active): void
    {
        Database::execute(
            'UPDATE schedule_slots SET is_active = :active, updated_at = NOW(6) WHERE id = :id',
            ['active' => $active ? 1 : 0, 'id' => $slotId]
        );
    }
}
