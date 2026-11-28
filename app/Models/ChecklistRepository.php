<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database;

/**
 * Data access for checklist templates, item groups and checklist items.
 *
 * Business rules enforced here:
 *  - Historic wording is never rewritten; only draft templates are editable.
 *  - "Clone to new version" copies groups + items into version N+1 (draft).
 *  - At most one active template: activating retires the previous one.
 */
final class ChecklistRepository
{
    /**
     * @return array<string,mixed>|null
     */
    public function findTemplate(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM checklist_templates WHERE id = :id',
            ['id' => $id]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findTemplateByCodeVersion(string $code, int $version): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM checklist_templates WHERE code = :code AND version = :version',
            ['code' => $code, 'version' => $version]
        );
    }

    public function nextVersion(string $code): int
    {
        return 1 + (int) Database::fetchValue(
            'SELECT COALESCE(MAX(version), 0) FROM checklist_templates WHERE code = :code',
            ['code' => $code]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function createTemplate(array $data): int
    {
        return Database::insert(
            'INSERT INTO checklist_templates (code, version, name, description, status,
                is_default, is_system, created_by, created_at, updated_at)
             VALUES (:code, :version, :name, :description, :status,
                :is_default, :is_system, :created_by, NOW(6), NOW(6))',
            [
                'code'        => (string) ($data['code'] ?? ''),
                'version'     => (int) ($data['version'] ?? 1),
                'name'        => (string) ($data['name'] ?? ''),
                'description' => $data['description'] ?? null,
                'status'      => (string) ($data['status'] ?? 'draft'),
                'is_default'  => (int) ($data['is_default'] ?? 0),
                'is_system'   => (int) ($data['is_system'] ?? 0),
                'created_by'  => $data['created_by'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateTemplate(int $id, array $data): void
    {
        $allowed = ['name', 'description', 'status', 'is_default', 'activated_at', 'retired_at'];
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
            'UPDATE checklist_templates SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $params
        );
    }

    /**
     * Activate a template; the previous active template (same code family) is retired.
     * Runs in a transaction for the single-active rule.
     */
    public function activate(int $templateId): void
    {
        Database::transaction(static function () use ($templateId): void {
            $template = Database::fetchOne(
                'SELECT id, code FROM checklist_templates WHERE id = :id FOR UPDATE',
                ['id' => $templateId]
            );

            if ($template === null) {
                throw new \RuntimeException('Checklist template not found.');
            }

            Database::execute(
                "UPDATE checklist_templates
                 SET status = 'retired', is_default = 0, retired_at = NOW(6), updated_at = NOW(6)
                 WHERE status = 'active' AND id != :id",
                ['id' => $templateId]
            );

            Database::execute(
                "UPDATE checklist_templates
                 SET status = 'active', is_default = 1, activated_at = NOW(6),
                     retired_at = NULL, updated_at = NOW(6)
                 WHERE id = :id",
                ['id' => $templateId]
            );
        });
    }

    /**
     * Retire a template without activating a replacement.
     */
    public function retire(int $templateId): void
    {
        Database::execute(
            "UPDATE checklist_templates
             SET status = 'retired', is_default = 0, retired_at = NOW(6), updated_at = NOW(6)
             WHERE id = :id",
            ['id' => $templateId]
        );
    }

    public function deleteTemplate(int $id): void
    {
        // Controller/service enforce dependency checks (draft/retired allowed when unused; active blocked).
        Database::execute(
            'DELETE FROM checklist_templates WHERE id = :id',
            ['id' => $id]
        );
    }

    /**
     * Clone a template (groups + items) into a new draft version.
     */
    public function cloneToNewVersion(int $sourceId, string $newName, ?int $createdBy): int
    {
        return Database::transaction(static function () use ($sourceId, $newName, $createdBy): int {
            $source = Database::fetchOne(
                'SELECT * FROM checklist_templates WHERE id = :id FOR UPDATE',
                ['id' => $sourceId]
            );

            if ($source === null) {
                throw new \RuntimeException('Source template not found.');
            }

            $newVersion = 1 + (int) Database::fetchValue(
                'SELECT COALESCE(MAX(version), 0) FROM checklist_templates WHERE code = :code',
                ['code' => $source['code']]
            );

            $newId = Database::insert(
                'INSERT INTO checklist_templates (code, version, name, description, status,
                    is_default, is_system, created_by, created_at, updated_at)
                 VALUES (:code, :version, :name, :description, \'draft\',
                    0, :is_system, :created_by, NOW(6), NOW(6))',
                [
                    'code'        => (string) $source['code'],
                    'version'     => $newVersion,
                    'name'        => $newName,
                    'description' => $source['description'],
                    'is_system'   => (int) $source['is_system'],
                    'created_by'  => $createdBy,
                ]
            );

            $groupMap = [];

            $groups = Database::fetchAll(
                'SELECT * FROM checklist_item_groups WHERE template_id = :template_id ORDER BY sort_order ASC, id ASC',
                ['template_id' => $sourceId]
            );

            foreach ($groups as $group) {
                $newGroupId = Database::insert(
                    'INSERT INTO checklist_item_groups (template_id, name, description, sort_order, created_at, updated_at)
                     VALUES (:template_id, :name, :description, :sort_order, NOW(6), NOW(6))',
                    [
                        'template_id' => $newId,
                        'name'        => (string) $group['name'],
                        'description' => $group['description'],
                        'sort_order'  => (int) $group['sort_order'],
                    ]
                );

                $groupMap[(int) $group['id']] = $newGroupId;
            }

            $items = Database::fetchAll(
                'SELECT * FROM checklist_items WHERE template_id = :template_id ORDER BY sort_order ASC, id ASC',
                ['template_id' => $sourceId]
            );

            foreach ($items as $item) {
                Database::execute(
                    'INSERT INTO checklist_items (template_id, group_id, code, prompt, help_text,
                        response_type, is_mandatory, requires_damage_on_no, allows_extra_damage,
                        sort_order, is_active, created_by, created_at, updated_at)
                     VALUES (:template_id, :group_id, :code, :prompt, :help_text,
                        :response_type, :is_mandatory, :requires_damage_on_no, :allows_extra_damage,
                        :sort_order, :is_active, :created_by, NOW(6), NOW(6))',
                    [
                        'template_id'           => $newId,
                        'group_id'              => isset($groupMap[(int) $item['group_id']])
                            ? $groupMap[(int) $item['group_id']]
                            : null,
                        'code'                  => (string) $item['code'],
                        'prompt'                => (string) $item['prompt'],
                        'help_text'             => $item['help_text'],
                        'response_type'         => (string) $item['response_type'],
                        'is_mandatory'          => (int) $item['is_mandatory'],
                        'requires_damage_on_no' => (int) $item['requires_damage_on_no'],
                        'allows_extra_damage'   => (int) $item['allows_extra_damage'],
                        'sort_order'            => (int) $item['sort_order'],
                        'is_active'             => (int) $item['is_active'],
                        'created_by'            => $createdBy,
                    ]
                );
            }

            return $newId;
        });
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function groupsFor(int $templateId): array
    {
        return Database::fetchAll(
            'SELECT * FROM checklist_item_groups WHERE template_id = :template_id
             ORDER BY sort_order ASC, id ASC',
            ['template_id' => $templateId]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findGroup(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM checklist_item_groups WHERE id = :id',
            ['id' => $id]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function createGroup(array $data): int
    {
        return Database::insert(
            'INSERT INTO checklist_item_groups (template_id, name, description, sort_order, created_at, updated_at)
             VALUES (:template_id, :name, :description, :sort_order, NOW(6), NOW(6))',
            [
                'template_id' => (int) ($data['template_id'] ?? 0),
                'name'        => (string) ($data['name'] ?? ''),
                'description' => $data['description'] ?? null,
                'sort_order'  => (int) ($data['sort_order'] ?? 0),
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateGroup(int $id, array $data): void
    {
        $allowed = ['name', 'description', 'sort_order'];
        $sets = [];
        $params = ['id' => $id];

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

        Database::execute(
            'UPDATE checklist_item_groups SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $params
        );
    }

    public function deleteGroup(int $id): void
    {
        // Items keep existing but become ungrouped (FK is ON DELETE SET NULL).
        Database::execute('DELETE FROM checklist_item_groups WHERE id = :id', ['id' => $id]);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function itemsFor(int $templateId, int $groupId = 0): array
    {
        if ($groupId > 0) {
            return Database::fetchAll(
                'SELECT * FROM checklist_items WHERE template_id = :template_id AND group_id = :group_id
                 ORDER BY sort_order ASC, id ASC',
                ['template_id' => $templateId, 'group_id' => $groupId]
            );
        }

        return Database::fetchAll(
            'SELECT * FROM checklist_items WHERE template_id = :template_id
             ORDER BY sort_order ASC, id ASC',
            ['template_id' => $templateId]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findItem(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM checklist_items WHERE id = :id',
            ['id' => $id]
        );
    }

    public function itemCodeExists(int $templateId, string $code, ?int $ignoreId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM checklist_items WHERE template_id = :template_id AND code = :code';
        $params = ['template_id' => $templateId, 'code' => $code];

        if ($ignoreId !== null) {
            $sql .= ' AND id != :ignore_id';
            $params['ignore_id'] = $ignoreId;
        }

        return (int) Database::fetchValue($sql, $params) > 0;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function createItem(array $data): int
    {
        $nextSort = 1 + (int) Database::fetchValue(
            'SELECT COALESCE(MAX(sort_order), 0) FROM checklist_items
             WHERE template_id = :template_id AND COALESCE(group_id, 0) = :group_id',
            [
                'template_id' => (int) ($data['template_id'] ?? 0),
                'group_id'    => (int) ($data['group_id'] ?? 0),
            ]
        );

        return Database::insert(
            'INSERT INTO checklist_items (template_id, group_id, code, prompt, help_text,
                response_type, is_mandatory, requires_damage_on_no, allows_extra_damage,
                sort_order, is_active, created_by, created_at, updated_at)
             VALUES (:template_id, :group_id, :code, :prompt, :help_text,
                :response_type, :is_mandatory, :requires_damage_on_no, :allows_extra_damage,
                :sort_order, :is_active, :created_by, NOW(6), NOW(6))',
            [
                'template_id'           => (int) ($data['template_id'] ?? 0),
                'group_id'              => !empty($data['group_id']) ? (int) $data['group_id'] : null,
                'code'                  => (string) ($data['code'] ?? ''),
                'prompt'                => (string) ($data['prompt'] ?? ''),
                'help_text'             => $data['help_text'] ?? null,
                'response_type'         => (string) ($data['response_type'] ?? 'yes_no'),
                'is_mandatory'          => (int) ($data['is_mandatory'] ?? 1),
                'requires_damage_on_no' => (int) ($data['requires_damage_on_no'] ?? 1),
                'allows_extra_damage'   => (int) ($data['allows_extra_damage'] ?? 1),
                'sort_order'            => (int) ($data['sort_order'] ?? $nextSort),
                'is_active'             => (int) ($data['is_active'] ?? 1),
                'created_by'            => $data['created_by'] ?? null,
            ]
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    public function updateItem(int $id, array $data): void
    {
        $allowed = ['group_id', 'code', 'prompt', 'help_text', 'response_type', 'is_mandatory',
            'requires_damage_on_no', 'allows_extra_damage', 'sort_order', 'is_active'];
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
            'UPDATE checklist_items SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $params
        );
    }

    public function deleteItem(int $id): void
    {
        Database::execute('DELETE FROM checklist_items WHERE id = :id', ['id' => $id]);
    }

    /**
     * Bulk assign items to a group (or ungroup) within the same draft template.
     * Items keep their relative selection order and are appended to the target group.
     *
     * @param array<int,int> $itemIds
     * @return int number of items moved
     */
    public function assignItemsToGroup(int $templateId, array $itemIds, ?int $groupId): int
    {
        if ($itemIds === []) {
            return 0;
        }

        return Database::transaction(static function () use ($templateId, $itemIds, $groupId): int {
            $moved = 0;
            foreach ($itemIds as $itemId) {
                $item = Database::fetchOne(
                    'SELECT id, template_id FROM checklist_items WHERE id = :id FOR UPDATE',
                    ['id' => $itemId]
                );
                if ($item === null || (int) $item['template_id'] !== $templateId) {
                    continue;
                }

                $nextSort = 1 + (int) Database::fetchValue(
                    'SELECT COALESCE(MAX(sort_order), 0) FROM checklist_items
                     WHERE template_id = :template_id AND COALESCE(group_id, 0) = :group_id',
                    [
                        'template_id' => $templateId,
                        'group_id'    => (int) ($groupId ?? 0),
                    ]
                );

                Database::execute(
                    'UPDATE checklist_items SET group_id = :group_id, sort_order = :sort_order, updated_at = NOW(6) WHERE id = :id',
                    [
                        'group_id'   => $groupId,
                        'sort_order' => $nextSort,
                        'id'         => $itemId,
                    ]
                );
                $moved++;
            }

            return $moved;
        });
    }

    /**
     * Swap sort_order of an item with its neighbour inside the same group.
     */
    public function moveItem(int $itemId, string $direction): void
    {
        Database::transaction(static function () use ($itemId, $direction): void {
            $item = Database::fetchOne(
                'SELECT id, template_id, group_id, sort_order FROM checklist_items
                 WHERE id = :id FOR UPDATE',
                ['id' => $itemId]
            );

            if ($item === null) {
                throw new \RuntimeException('Checklist item not found.');
            }

            $neighbour = Database::fetchOne(
                'SELECT id, sort_order FROM checklist_items
                 WHERE template_id = :template_id
                   AND COALESCE(group_id, 0) = :group_id
                   AND sort_order ' . ($direction === 'up' ? '<' : '>') . ' :sort_order
                 ORDER BY sort_order ' . ($direction === 'up' ? 'DESC' : 'ASC') . ' LIMIT 1',
                [
                    'template_id' => (int) $item['template_id'],
                    'group_id'    => (int) ($item['group_id'] ?? 0),
                    'sort_order'  => (int) $item['sort_order'],
                ]
            );

            if ($neighbour === null) {
                return;
            }

            $mySort = (int) $item['sort_order'];
            $theirSort = (int) $neighbour['sort_order'];

            Database::execute(
                'UPDATE checklist_items SET sort_order = :sort_order, updated_at = NOW(6) WHERE id = :id',
                ['sort_order' => $theirSort, 'id' => (int) $item['id']]
            );

            Database::execute(
                'UPDATE checklist_items SET sort_order = :sort_order, updated_at = NOW(6) WHERE id = :id',
                ['sort_order' => $mySort, 'id' => (int) $neighbour['id']]
            );
        });
    }

    /**
     * Paginated template register.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginateTemplates(array $filters, int $perPage, int $offset): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['search'])) {
            $where[] = '(t.code LIKE :search OR t.name LIKE :search OR t.description LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['status'])) {
            $where[] = 't.status = :status';
            $params['status'] = (string) $filters['status'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM checklist_templates t WHERE ' . $clause,
            $params
        );

        $perPage = (int) $perPage;
        $offset = (int) $offset;
        $items = Database::fetchAll(
            'SELECT t.id, t.code, t.version, t.name, t.description, t.status, t.is_default,
                    t.is_system, t.activated_at, t.retired_at, t.created_at,
                    (SELECT COUNT(*) FROM checklist_items i WHERE i.template_id = t.id) AS item_count
             FROM checklist_templates t WHERE ' . $clause . '
             ORDER BY t.code ASC, t.version DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['items' => $items, 'total' => $total];
    }
}
