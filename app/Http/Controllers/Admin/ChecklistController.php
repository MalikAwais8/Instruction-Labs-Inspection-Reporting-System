<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChecklistRepository;
use App\Services\AdminForceDeleteService;
use App\Services\AuditService;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

/**
 * Checklist template administration.
 *
 * Draft templates are fully editable. Active/retired templates are frozen:
 * historic inspection wording is never rewritten. Cloning to a new version
 * copies groups and items into a fresh draft.
 */
final class ChecklistController extends Controller
{
    private ChecklistRepository $checklists;

    public function __construct()
    {
        $this->checklists = new ChecklistRepository();
    }

    public function index()
    {
        $filters = [
            'search' => trim((string) $this->query('search', '')),
            'status' => (string) $this->query('status', ''),
        ];

        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $result = $this->checklists->paginateTemplates($filters, $perPage, $offset);

        return $this->view('admin/checklists/index', [
            'title'       => 'Checklist templates',
            'templates'   => $result['items'],
            'paginator'   => new Paginator($result['items'], $result['total'], $perPage, $page),
            'filters'     => $filters,
            'queryString' => http_build_query(array_filter([
                'search' => $filters['search'],
                'status' => $filters['status'],
            ])),
        ]);
    }

    public function create()
    {
        return $this->view('admin/checklists/create', ['title' => 'Create checklist template']);
    }

    public function store()
    {
        $code = strtolower(trim((string) $this->post('code', '')));
        $name = trim((string) $this->post('name', ''));

        $validator = $this->validate(
            ['code' => $code, 'name' => $name],
            [
                'code' => 'required|string|max:50|slug',
                'name' => 'required|string|max:150',
            ],
            ['code' => 'Template code', 'name' => 'Template name']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.checklists.create');
        }

        if ($this->checklists->findTemplateByCodeVersion($code, 1) !== null) {
            Session::flash('error', 'A template with this code already exists.');

            return $this->redirect('admin.checklists.create');
        }

        $id = $this->checklists->createTemplate([
            'code'        => $code,
            'version'     => 1,
            'name'        => $name,
            'description' => trim((string) $this->post('description', '')) ?: null,
            'status'      => 'draft',
            'created_by'  => $this->userId(),
        ]);

        AuditService::log('checklists.created', 'checklist_template', (string) $id, 'Created checklist template ' . $code);

        Session::flash('success', 'The draft template has been created. Add groups and items, then activate it.');

        return $this->redirect('admin.checklists.show', ['id' => $id]);
    }

    public function show()
    {
        $template = $this->checklists->findTemplate($this->intParam('id'));

        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        $groups = $this->checklists->groupsFor((int) $template['id']);
        $items = $this->checklists->itemsFor((int) $template['id']);

        // Group items by group id for display; keep ungrouped at the end.
        $byGroup = [];
        $ungrouped = [];

        foreach ($items as $item) {
            if (!empty($item['group_id'])) {
                $byGroup[(int) $item['group_id']][] = $item;
            } else {
                $ungrouped[] = $item;
            }
        }

        return $this->view('admin/checklists/show', [
            'title'    => $template['name'] . ' · v' . $template['version'],
            'template' => $template,
            'groups'   => $groups,
            'itemsByGroup' => $byGroup,
            'ungrouped'    => $ungrouped,
        ]);
    }

    public function update()
    {
        $id = $this->intParam('id');
        $template = $this->checklists->findTemplate($id);

        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        // Template metadata (name/description) can be edited; structural changes remain draft-only.

        $name = trim((string) $this->post('name', $template['name']));

        $validator = $this->validate(
            ['name' => $name],
            ['name' => 'required|string|max:150'],
            ['name' => 'Template name']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.checklists.show', ['id' => $id]);
        }

        $this->checklists->updateTemplate($id, [
            'name'        => $name,
            'description' => trim((string) $this->post('description', '')) ?: null,
        ]);

        AuditService::log('checklists.updated', 'checklist_template', (string) $id, 'Updated checklist template details ' . $template['code']);

        Session::flash('success', 'The template has been saved.');

        return $this->redirect('admin.checklists.show', ['id' => $id]);
    }

    public function clone()
    {
        $id = $this->intParam('id');
        $template = $this->checklists->findTemplate($id);

        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        $name = trim((string) $this->post('name', ''));

        if ($name === '') {
            $name = $template['name'] . ' (v-next)';
        }

        try {
            $newId = $this->checklists->cloneToNewVersion($id, $name, $this->userId());
        } catch (\Throwable $e) {
            Session::flash('error', 'The template could not be cloned. ' . $e->getMessage());

            return $this->redirect('admin.checklists.show', ['id' => $id]);
        }

        AuditService::log(
            'checklists.cloned',
            'checklist_template',
            (string) $newId,
            'Cloned template ' . $template['code'] . ' v' . $template['version'] . ' to a new draft version',
            ['source_id' => $id]
        );

        Session::flash('success', 'A new draft version has been created from this template.');

        return $this->redirect('admin.checklists.show', ['id' => $newId]);
    }

    public function activate()
    {
        $id = $this->intParam('id');
        $template = $this->checklists->findTemplate($id);

        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        if ($this->checklists->itemsFor($id) === []) {
            Session::flash('error', 'Add at least one checklist item before activating this template.');

            return $this->redirect('admin.checklists.show', ['id' => $id]);
        }

        try {
            $this->checklists->activate($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'The template could not be activated. ' . $e->getMessage());

            return $this->redirect('admin.checklists.show', ['id' => $id]);
        }

        AuditService::log('checklists.activated', 'checklist_template', (string) $id, 'Activated checklist template ' . $template['code'] . ' v' . $template['version']);

        Session::flash('success', 'The template is now active. Any previous active template has been retired.');

        return $this->redirect('admin.checklists.show', ['id' => $id]);
    }

    public function retire()
    {
        $id = $this->intParam('id');
        $template = $this->checklists->findTemplate($id);

        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        $this->checklists->retire($id);

        AuditService::log('checklists.retired', 'checklist_template', (string) $id, 'Retired checklist template ' . $template['code']);

        Session::flash('success', 'The template has been retired.');

        return $this->redirect('admin.checklists.show', ['id' => $id]);
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $template = $this->checklists->findTemplate($id);

        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        $check = \App\Services\AdminDeletionService::forChecklistTemplate($id);
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.checklists.show', ['id' => $id]);
        }

        try {
            $this->checklists->deleteTemplate($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot delete this template due to database constraints. ' . \App\Services\AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.checklists.show', ['id' => $id]);
        }

        AuditService::log('checklists.deleted', 'checklist_template', (string) $id, 'Deleted draft template ' . $template['code']);

        Session::flash('success', 'The draft template has been deleted.');

        return $this->redirect('admin.checklists.index');
    }

    /**
     * Administrator-only destructive delete of a template and everything that
     * depends on it (inspections, schedules, periods, requirements, reports).
     */
    public function forceDestroy()
    {
        $id = $this->intParam('id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a checklist template.');
        }

        $template = $this->checklists->findTemplate($id);
        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        try {
            $counts = AdminForceDeleteService::checklistTemplate($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.checklists.show', ['id' => $id]);
        }

        AuditService::log(
            'checklists.force_deleted',
            'checklist_template',
            (string) $id,
            'Force-deleted checklist template ' . ($template['code'] ?? '') . ' and dependent data',
            ['template' => $template, 'deleted' => $counts],
            'warning'
        );

        Session::flash('success', sprintf(
            'Force-deleted template "%s" with %d inspection(s), %d schedule(s), %d period(s) and %d damage report(s). Its groups/items were removed with the template.',
            (string) ($template['code'] ?? ''),
            (int) ($counts['inspections'] ?? 0),
            (int) ($counts['schedules'] ?? 0),
            (int) ($counts['periods'] ?? 0),
            (int) ($counts['damage_reports'] ?? 0)
        ));

        return $this->redirect('admin.checklists.index');
    }

    public function bulk()
    {
        $action = (string) $this->post('bulk_action', '');
        $ids = $this->post('ids', []);
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($v) => $v > 0)));

        if ($action === '' || $ids === []) {
            Session::flash('error', 'Select at least one template and choose a bulk action.');

            return $this->redirect('admin.checklists.index');
        }

        $allowed = ['retire', 'delete_drafts'];
        if (!in_array($action, $allowed, true)) {
            Session::flash('error', 'Invalid bulk action.');

            return $this->redirect('admin.checklists.index');
        }

        $done = 0;
        $skipped = 0;
        $reasons = [];

        foreach ($ids as $id) {
            $template = $this->checklists->findTemplate($id);
            if ($template === null) {
                $skipped++;
                continue;
            }

            try {
                if ($action === 'retire') {
                    if (($template['status'] ?? '') !== 'active') {
                        $skipped++;
                        continue;
                    }
                    $this->checklists->retire($id);
                    AuditService::log('checklists.retired', 'checklist_template', (string) $id, 'Retired checklist template ' . $template['code'], ['bulk' => true]);
                    $done++;
                } elseif ($action === 'delete_drafts') {
                    $check = \App\Services\AdminDeletionService::forChecklistTemplate($id);
                    if (!$check['deletable']) {
                        $skipped++;
                        $reasons[] = ($template['code'] ?? (string) $id) . ': ' . \App\Services\AdminDeletionService::formatExplanation($check);
                        continue;
                    }
                    $this->checklists->deleteTemplate($id);
                    AuditService::log('checklists.deleted', 'checklist_template', (string) $id, 'Deleted draft template ' . $template['code'], ['bulk' => true]);
                    $done++;
                }
            } catch (\Throwable $e) {
                $skipped++;
            }
        }

        $label = $action === 'retire' ? 'retired' : 'deleted';
        $msg = $done . ' template(s) ' . $label . '.';
        if ($skipped > 0) {
            $msg .= ' ' . $skipped . ' skipped.';
            if ($reasons !== []) {
                $msg .= ' Details: ' . implode(' | ', array_slice($reasons, 0, 3));
                if (count($reasons) > 3) {
                    $msg .= ' (+' . (count($reasons) - 3) . ' more)';
                }
            }
        }
        Session::flash($done > 0 ? 'success' : 'error', $msg);

        return $this->redirect('admin.checklists.index');
    }

    // ------------------------------------------------------------------ groups

    public function storeGroup()
    {
        $templateId = (int) $this->post('template_id', 0);
        $template = $this->checklists->findTemplate($templateId);

        if ($template === null || $template['status'] !== 'draft') {
            Session::flash('error', 'Groups can only be added to draft templates.');

            return $this->redirect('admin.checklists.index');
        }

        $name = trim((string) $this->post('name', ''));

        $validator = $this->validate(
            ['name' => $name],
            ['name' => 'required|string|max:120'],
            ['name' => 'Group name']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.checklists.show', ['id' => $templateId]);
        }

        $id = $this->checklists->createGroup([
            'template_id' => $templateId,
            'name'        => $name,
            'description' => trim((string) $this->post('description', '')) ?: null,
            'sort_order'  => count($this->checklists->groupsFor($templateId)) + 1,
        ]);

        AuditService::log('checklists.group.created', 'checklist_template', (string) $templateId, 'Added checklist group ' . $name, ['group_id' => $id]);

        Session::flash('success', 'The group has been added.');

        return $this->redirect('admin.checklists.show', ['id' => $templateId]);
    }

    public function updateGroup()
    {
        $groupId = $this->intParam('group_id');
        $group = $this->checklists->findGroup($groupId);

        if ($group === null) {
            Session::flash('error', 'Group not found.');

            return $this->redirect('admin.checklists.index');
        }

        $template = $this->checklists->findTemplate((int) $group['template_id']);

        if ($template === null || $template['status'] !== 'draft') {
            Session::flash('error', 'Groups on non-draft templates are frozen.');

            return $this->redirect('admin.checklists.show', ['id' => $group['template_id']]);
        }

        $name = trim((string) $this->post('name', $group['name']));

        if ($name === '') {
            Session::flash('error', 'The group name cannot be empty.');

            return $this->redirect('admin.checklists.show', ['id' => $group['template_id']]);
        }

        $this->checklists->updateGroup($groupId, [
            'name'        => $name,
            'description' => trim((string) $this->post('description', '')) ?: null,
        ]);

        Session::flash('success', 'The group has been saved.');

        return $this->redirect('admin.checklists.show', ['id' => $group['template_id']]);
    }

    public function destroyGroup()
    {
        $groupId = $this->intParam('group_id');
        $group = $this->checklists->findGroup($groupId);

        if ($group === null) {
            Session::flash('error', 'Group not found.');

            return $this->redirect('admin.checklists.index');
        }

        $check = \App\Services\AdminDeletionService::forChecklistGroup($groupId);
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.checklists.show', ['id' => $group['template_id']]);
        }

        $this->checklists->deleteGroup($groupId);

        AuditService::log('checklists.group.deleted', 'checklist_template', (string) $group['template_id'], 'Removed checklist group ' . $group['name']);

        Session::flash('success', 'The group has been removed. Its items are now ungrouped.');

        return $this->redirect('admin.checklists.show', ['id' => $group['template_id']]);
    }

    /**
     * Administrator-only: remove a group even on a non-draft template.
     */
    public function forceDestroyGroup()
    {
        $groupId = $this->intParam('group_id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a checklist group.');
        }

        $group = $this->checklists->findGroup($groupId);
        if ($group === null) {
            Session::flash('error', 'Group not found.');

            return $this->redirect('admin.checklists.index');
        }

        try {
            AdminForceDeleteService::checklistGroup($groupId);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.checklists.show', ['id' => $group['template_id']]);
        }

        AuditService::log('checklists.group.force_deleted', 'checklist_template', (string) $group['template_id'], 'Force-removed checklist group ' . $group['name'], ['group' => $group], 'warning');

        Session::flash('success', 'The group has been force-removed. Its items are now ungrouped.');

        return $this->redirect('admin.checklists.show', ['id' => $group['template_id']]);
    }

    // ------------------------------------------------------------------- items

    public function storeItem()
    {
        $templateId = (int) $this->post('template_id', 0);
        $template = $this->checklists->findTemplate($templateId);

        if ($template === null || $template['status'] !== 'draft') {
            Session::flash('error', 'Items can only be added to draft templates.');

            return $this->redirect('admin.checklists.index');
        }

        $code = strtoupper(trim((string) $this->post('code', '')));
        $prompt = trim((string) $this->post('prompt', ''));
        $responseType = (string) $this->post('response_type', 'yes_no');

        $validator = $this->validate(
            ['code' => $code, 'prompt' => $prompt, 'response_type' => $responseType],
            [
                'code'          => 'required|string|max:40|regex:/^[A-Z0-9_-]+$/',
                'prompt'        => 'required|string|max:2000',
                'response_type' => 'required|in:yes_no,yes_no_na',
            ],
            ['code' => 'Item code', 'prompt' => 'Prompt', 'response_type' => 'Response type']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.checklists.show', ['id' => $templateId]);
        }

        if ($this->checklists->itemCodeExists($templateId, $code)) {
            Session::flash('error', 'An item with this code already exists in this template.');

            return $this->redirect('admin.checklists.show', ['id' => $templateId]);
        }

        $id = $this->checklists->createItem([
            'template_id'           => $templateId,
            'group_id'              => (int) $this->post('group_id', 0),
            'code'                  => $code,
            'prompt'                => $prompt,
            'help_text'             => trim((string) $this->post('help_text', '')) ?: null,
            'response_type'         => $responseType,
            'is_mandatory'          => $this->post('is_mandatory') ? 1 : 0,
            'requires_damage_on_no' => $this->post('requires_damage_on_no') ? 1 : 0,
            'allows_extra_damage'   => $this->post('allows_extra_damage') ? 1 : 0,
            'is_active'             => 1,
            'created_by'            => $this->userId(),
        ]);

        AuditService::log('checklists.item.created', 'checklist_template', (string) $templateId, 'Added checklist item ' . $code, ['item_id' => $id]);

        Session::flash('success', 'The checklist item has been added.');

        return $this->redirect('admin.checklists.show', ['id' => $templateId]);
    }

    public function updateItem()
    {
        $itemId = $this->intParam('item_id');
        $item = $this->checklists->findItem($itemId);

        if ($item === null) {
            Session::flash('error', 'Checklist item not found.');

            return $this->redirect('admin.checklists.index');
        }

        $template = $this->checklists->findTemplate((int) $item['template_id']);

        if ($template === null || $template['status'] !== 'draft') {
            Session::flash('error', 'Items on non-draft templates are frozen. Clone the template to a new version to change wording.');

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        $code = strtoupper(trim((string) $this->post('code', $item['code'])));
        $prompt = trim((string) $this->post('prompt', $item['prompt']));
        $responseType = (string) $this->post('response_type', $item['response_type']);

        $validator = $this->validate(
            ['code' => $code, 'prompt' => $prompt, 'response_type' => $responseType],
            [
                'code'          => 'required|string|max:40|regex:/^[A-Z0-9_-]+$/',
                'prompt'        => 'required|string|max:2000',
                'response_type' => 'required|in:yes_no,yes_no_na',
            ],
            ['code' => 'Item code', 'prompt' => 'Prompt', 'response_type' => 'Response type']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        if ($this->checklists->itemCodeExists((int) $item['template_id'], $code, $itemId)) {
            Session::flash('error', 'An item with this code already exists in this template.');

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        $this->checklists->updateItem($itemId, [
            'group_id'              => (int) $this->post('group_id', (int) ($item['group_id'] ?? 0)),
            'code'                  => $code,
            'prompt'                => $prompt,
            'help_text'             => trim((string) $this->post('help_text', '')) ?: null,
            'response_type'         => $responseType,
            'is_mandatory'          => $this->post('is_mandatory') ? 1 : 0,
            'requires_damage_on_no' => $this->post('requires_damage_on_no') ? 1 : 0,
            'allows_extra_damage'   => $this->post('allows_extra_damage') ? 1 : 0,
            'is_active'             => $this->post('is_active') ? 1 : 0,
        ]);

        AuditService::log('checklists.item.updated', 'checklist_template', (string) $item['template_id'], 'Updated checklist item ' . $code, ['item_id' => $itemId]);

        Session::flash('success', 'The checklist item has been saved.');

        return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
    }

    public function moveItem()
    {
        $itemId = $this->intParam('item_id');
        $item = $this->checklists->findItem($itemId);

        if ($item === null) {
            Session::flash('error', 'Checklist item not found.');

            return $this->redirect('admin.checklists.index');
        }

        $template = $this->checklists->findTemplate((int) $item['template_id']);

        if ($template === null || $template['status'] !== 'draft') {
            Session::flash('error', 'Items on non-draft templates cannot be reordered.');

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        $direction = (string) $this->post('direction', 'up');

        if (!in_array($direction, ['up', 'down'], true)) {
            Session::flash('error', 'Invalid reorder direction.');

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        $this->checklists->moveItem($itemId, $direction);

        return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
    }

    public function destroyItem()
    {
        $itemId = $this->intParam('item_id');
        $item = $this->checklists->findItem($itemId);

        if ($item === null) {
            Session::flash('error', 'Checklist item not found.');

            return $this->redirect('admin.checklists.index');
        }

        $check = \App\Services\AdminDeletionService::forChecklistItem($itemId);
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        try {
            $this->checklists->deleteItem($itemId);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot delete this checklist item due to database constraints. ' . \App\Services\AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        AuditService::log('checklists.item.deleted', 'checklist_template', (string) $item['template_id'], 'Deleted checklist item ' . $item['code'], ['item_id' => $itemId]);

        Session::flash('success', 'The checklist item has been deleted.');

        return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
    }

    /**
     * Administrator-only: delete an item even when its template is not a draft
     * or when inspection answers reference it (those answers are removed).
     */
    public function forceDestroyItem()
    {
        $itemId = $this->intParam('item_id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a checklist item.');
        }

        $item = $this->checklists->findItem($itemId);
        if ($item === null) {
            Session::flash('error', 'Checklist item not found.');

            return $this->redirect('admin.checklists.index');
        }

        try {
            $counts = AdminForceDeleteService::checklistItem($itemId);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
        }

        AuditService::log(
            'checklists.item.force_deleted',
            'checklist_template',
            (string) $item['template_id'],
            'Force-deleted checklist item ' . $item['code'],
            ['item' => $item, 'deleted' => $counts],
            'warning'
        );

        Session::flash('success', sprintf(
            'Force-deleted checklist item "%s" and removed %d inspection answer(s) that referenced it.',
            (string) $item['code'],
            (int) ($counts['answers'] ?? 0)
        ));

        return $this->redirect('admin.checklists.show', ['id' => $item['template_id']]);
    }

    public function bulkItems()
    {
        $templateId = $this->intParam('id');
        $template = $this->checklists->findTemplate($templateId);

        if ($template === null) {
            Session::flash('error', 'Checklist template not found.');

            return $this->redirect('admin.checklists.index');
        }

        if (($template['status'] ?? '') !== 'draft') {
            Session::flash('error', 'Checklist items can be bulk-grouped only on draft templates. Clone to a new draft for structural changes.');

            return $this->redirect('admin.checklists.show', ['id' => $templateId]);
        }

        $action = (string) $this->post('bulk_action', '');
        $ids = $this->post('item_ids', []);
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($v) => $v > 0)));

        if ($action === '' || $ids === []) {
            Session::flash('error', 'Select at least one checklist item and choose a bulk action.');

            return $this->redirect('admin.checklists.show', ['id' => $templateId]);
        }

        if ($action === 'assign_group') {
            $targetGroupId = (int) $this->post('target_group_id', 0);
            $groupId = null;
            if ($targetGroupId > 0) {
                $group = $this->checklists->findGroup($targetGroupId);
                if ($group === null || (int) ($group['template_id'] ?? 0) !== $templateId) {
                    Session::flash('error', 'Selected group is not valid for this template.');

                    return $this->redirect('admin.checklists.show', ['id' => $templateId]);
                }
                $groupId = $targetGroupId;
            }

            try {
                $moved = $this->checklists->assignItemsToGroup($templateId, $ids, $groupId);
            } catch (\Throwable $e) {
                Session::flash('error', 'Could not move selected items: ' . $e->getMessage());

                return $this->redirect('admin.checklists.show', ['id' => $templateId]);
            }

            AuditService::log('checklists.items.bulk_grouped', 'checklist_template', (string) $templateId, 'Bulk-moved checklist items to group', [
                'count' => $moved,
                'group_id' => $groupId,
                'item_ids' => $ids,
            ]);

            Session::flash('success', $moved . ' item(s) moved to ' . ($groupId === null ? 'Ungrouped' : 'the selected group') . '.');

            return $this->redirect('admin.checklists.show', ['id' => $templateId]);
        }

        Session::flash('error', 'Invalid bulk action for checklist items.');

        return $this->redirect('admin.checklists.show', ['id' => $templateId]);
    }
}
