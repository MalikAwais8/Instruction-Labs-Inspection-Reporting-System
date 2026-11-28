<?php
/**
 * Checklist template detail: groups, items and lifecycle actions.
 *
 * @var string $title
 * @var array<string,mixed> $template
 * @var array<int,array<string,mixed>> $groups
 * @var array<int,array<int,array<string,mixed>>> $itemsByGroup
 * @var array<int,array<string,mixed>> $ungrouped
 */

$isDraft = $template['status'] === 'draft';
$canManage = can('checklists.manage');
$canForceDelete = $canManage && can_any(['system.config', 'system.force_delete']);
$editable = $isDraft && $canManage;
$old = old_input();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= e(route('admin.checklists.index')) ?>" class="btn btn-sm btn-outline-secondary">Back to templates</a>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canManage): ?>
            <form method="post" action="<?= e(route('admin.checklists.clone', ['id' => $template['id']])) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="name" value="<?= e((string) $template['name']) ?> (next)">
                <button type="submit" class="btn btn-sm btn-outline-primary"><?= icon('pencil') ?> Clone to new version</button>
            </form>
            <?php if ($template['status'] !== 'active'): ?>
                <form method="post" action="<?= e(route('admin.checklists.activate', ['id' => $template['id']])) ?>" data-preserve-scroll="1">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-success" data-confirm="Activate this template? The current active template will be retired.">
                        <?= icon('check') ?> Activate
                    </button>
                </form>
            <?php else: ?>
                <form method="post" action="<?= e(route('admin.checklists.retire', ['id' => $template['id']])) ?>" data-preserve-scroll="1">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-warning" data-confirm="Retire this template?">
                        <?= icon('x') ?> Retire
                    </button>
                </form>
            <?php endif; ?>
            <?php if ($template['status'] !== 'active'): ?>
                <form method="post" action="<?= e(route('admin.checklists.destroy', ['id' => $template['id']])) ?>" data-preserve-scroll="1">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this template and all of its groups/items? This is only allowed when it is not in use by schedules or inspections.">
                        <?= icon('trash') ?> Delete template
                    </button>
                </form>
            <?php endif; ?>
            <?php if ($canForceDelete): ?>
                <form method="post" action="<?= e(route('admin.checklists.force_destroy', ['id' => $template['id']])) ?>" data-preserve-scroll="1">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="FORCE DELETE template '<?= e((string) $template['code']) ?>'? This permanently removes the template, its groups/items, AND every inspection and schedule that uses it (including their periods, requirements, answers and linked damage reports). This cannot be undone.">
                        <?= icon('trash') ?> Force delete (admin)
                    </button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h2 class="h5 mb-1">
                    <?= e((string) $template['name']) ?>
                    <span class="badge text-bg-light border ms-2">v<?= e((string) $template['version']) ?></span>
                    <span class="badge <?= $template['status'] === 'active' ? 'text-bg-success' : ($template['status'] === 'draft' ? 'text-bg-secondary' : 'text-bg-dark border') ?> ms-1">
                        <?= e((string) $template['status']) ?>
                    </span>
                    <?php if ((int) $template['is_default'] === 1): ?>
                        <span class="badge text-bg-primary ms-1">default</span>
                    <?php endif; ?>
                    <?php if ((int) $template['is_system'] === 1): ?>
                        <span class="badge text-bg-info ms-1">system</span>
                    <?php endif; ?>
                </h2>
                <p class="text-secondary mb-1"><code><?= e((string) $template['code']) ?></code></p>
                <?php if (!empty($template['description'])): ?>
                    <p class="small mb-0"><?= e((string) $template['description']) ?></p>
                <?php endif; ?>
            </div>
            <div class="small text-secondary text-end">
                <div>Activated: <?= e(format_datetime($template['activated_at'] ?? null)) ?></div>
                <div>Retired: <?= e(format_datetime($template['retired_at'] ?? null)) ?></div>
                <div>Created: <?= e(format_datetime($template['created_at'] ?? null)) ?></div>
            </div>
        </div>

        <?php if (!$isDraft && $canManage): ?>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <hr class="my-3">
            <form method="post" action="<?= e(route('admin.checklists.update', ['id' => $template['id']])) ?>" class="row g-2 align-items-end" data-preserve-scroll="1">
                <?= csrf_field() ?>
                <div class="col-md-5">
                    <label for="name" class="form-label small">Name</label>
                    <input type="text" class="form-control form-control-sm" id="name" name="name" maxlength="150"
                           value="<?= e((string) $template['name']) ?>" required>
                </div>
                <div class="col-md-5">
                    <label for="description" class="form-label small">Description</label>
                    <input type="text" class="form-control form-control-sm" id="description" name="description"
                           maxlength="255" value="<?= e((string) ($template['description'] ?? '')) ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100"><?= icon('check') ?> Save</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- groups -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 text-uppercase text-secondary mb-3">Item groups</h2>

        <?php if ($groups === []): ?>
            <p class="small text-secondary">No groups yet. Items can be added without a group.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                    <tr>
                        <th scope="col">Sort</th>
                        <th scope="col">Name</th>
                        <th scope="col">Description</th>
                        <th scope="col">Items</th>
                        <?php if ($editable || $canForceDelete): ?><th scope="col" class="text-end">Actions</th><?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($groups as $group): ?>
                        <?php $groupItems = $itemsByGroup[(int) $group['id']] ?? []; ?>
                        <tr>
                            <td class="small text-secondary"><?= e((string) $group['sort_order']) ?></td>
                            <td><?= e((string) $group['name']) ?></td>
                            <td class="small text-secondary"><?= e((string) ($group['description'] ?? '—')) ?></td>
                            <td class="small"><?= e((string) count($groupItems)) ?></td>
                            <?php if ($editable || $canForceDelete): ?>
                                <td class="text-end">
                                    <?php if ($editable): ?>
                                        <form method="post" action="<?= e(route('admin.checklists.groups.destroy', ['group_id' => $group['id']])) ?>" class="d-inline" data-preserve-scroll="1">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    data-confirm="Remove this group? Its items become ungrouped."><?= icon('trash') ?></button>
                                        </form>
                                    <?php elseif ($canForceDelete): ?>
                                        <form method="post" action="<?= e(route('admin.checklists.groups.force_destroy', ['group_id' => $group['id']])) ?>" class="d-inline" data-preserve-scroll="1">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-danger"
                                                    data-confirm="FORCE DELETE group '<?= e((string) $group['name']) ?>' from this non-draft template? Its items become ungrouped. This cannot be undone."><?= icon('trash') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($editable): ?>
            <hr class="my-3">
            <form method="post" action="<?= e(route('admin.checklists.groups.store')) ?>" class="row g-2 align-items-end" data-preserve-scroll="1">
                <?= csrf_field() ?>
                <input type="hidden" name="template_id" value="<?= e((string) $template['id']) ?>">
                <div class="col-md-4">
                    <label for="group_name" class="form-label small">New group name</label>
                    <input type="text" class="form-control form-control-sm" id="group_name" name="name"
                           maxlength="120" required placeholder="e.g. Computers">
                </div>
                <div class="col-md-6">
                    <label for="group_description" class="form-label small">Description</label>
                    <input type="text" class="form-control form-control-sm" id="group_description" name="description"
                           maxlength="255">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100"><?= icon('plus') ?> Add group</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- items -->
<div class="card shadow-sm mb-4" id="checklist-items">
    <div class="card-body">
        <h2 class="h6 text-uppercase text-secondary mb-3">Checklist items</h2>

        <?php if ($editable): ?>
            <form method="post" action="<?= e(route('admin.checklists.items.bulk', ['id' => $template['id']])) ?>" id="checklist-items-bulk-form" class="border rounded p-3 mb-3 bg-light" data-preserve-scroll="1">
                <?= csrf_field() ?>
                <input type="hidden" name="bulk_action" value="assign_group">
                <div class="d-flex flex-wrap align-items-end gap-2">
                    <div class="form-check me-2">
                        <input class="form-check-input" type="checkbox" id="checklist-items-select-all">
                        <label class="form-check-label small" for="checklist-items-select-all">Select all</label>
                    </div>
                    <div>
                        <label for="target_group_id" class="form-label small mb-1">Move selected items to group</label>
                        <select class="form-select form-select-sm" id="target_group_id" name="target_group_id" style="min-width:14rem">
                            <option value="0">— Ungrouped —</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= e((string) $group['id']) ?>"><?= e((string) $group['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-primary" id="checklist-items-bulk-apply" disabled>Move selected</button>
                    <span class="small text-secondary" id="checklist-items-bulk-count">0 selected</span>
                </div>
            </form>
        <?php elseif ($canManage): ?>
        <?php endif; ?>

        <?php
        $renderItems = static function (array $rows) use ($template, $editable, $groups, $canForceDelete): void {
            foreach ($rows as $item): ?>
                <div class="border rounded p-3 mb-2 checklist-item-row" id="item-<?= e((string) $item['id']) ?>">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div class="d-flex align-items-start gap-2 flex-grow-1">
                            <?php if ($editable): ?>
                                <div class="pt-1">
                                    <input class="form-check-input checklist-item-select" type="checkbox" name="item_ids[]" value="<?= e((string) $item['id']) ?>" form="checklist-items-bulk-form" aria-label="Select item <?= e((string) $item['code']) ?>">
                                </div>
                            <?php endif; ?>
                            <div>
                                <code><?= e((string) $item['code']) ?></code>
                                <?php if ((int) $item['is_mandatory'] === 1): ?>
                                    <span class="badge text-bg-warning ms-1">mandatory</span>
                                <?php endif; ?>
                                <span class="badge text-bg-light border ms-1"><?= e((string) $item['response_type']) ?></span>
                                <?php if ((int) $item['is_active'] !== 1): ?>
                                    <span class="badge text-bg-secondary ms-1">inactive</span>
                                <?php endif; ?>
                                <?php if ((int) $item['requires_damage_on_no'] === 1): ?>
                                    <span class="badge text-bg-light border ms-1">damage on no</span>
                                <?php endif; ?>
                                <?php if ((int) $item['allows_extra_damage'] === 1): ?>
                                    <span class="badge text-bg-light border ms-1">extra damage</span>
                                <?php endif; ?>
                                <div class="mt-1"><?= e((string) $item['prompt']) ?></div>
                                <?php if (!empty($item['help_text'])): ?>
                                    <div class="small text-secondary mt-1"><?= e((string) $item['help_text']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($editable || $canForceDelete): ?>
                            <div class="d-flex gap-1 flex-shrink-0">
                                <?php if ($editable): ?>
                                <form method="post" action="<?= e(route('admin.checklists.items.move', ['item_id' => $item['id']])) ?>" data-preserve-scroll="1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Move up"><?= icon('chev-up') ?></button>
                                </form>
                                <form method="post" action="<?= e(route('admin.checklists.items.move', ['item_id' => $item['id']])) ?>" data-preserve-scroll="1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Move down"><?= icon('chev-down') ?></button>
                                </form>
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-checklist-edit-item
                                        data-item='<?= e(json_encode([
                                            'id' => (string) $item['id'],
                                            'code' => (string) $item['code'],
                                            'prompt' => (string) $item['prompt'],
                                            'help_text' => (string) ($item['help_text'] ?? ''),
                                            'group_id' => (string) ($item['group_id'] ?? 0),
                                            'response_type' => (string) $item['response_type'],
                                            'is_active' => (string) $item['is_active'],
                                            'is_mandatory' => (string) $item['is_mandatory'],
                                            'requires_damage_on_no' => (string) $item['requires_damage_on_no'],
                                            'allows_extra_damage' => (string) $item['allows_extra_damage'],
                                            'editUrl' => route('admin.checklists.items.update', ['item_id' => $item['id']]),
                                        ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>'
                                        aria-label="Edit item"><?= icon('pencil') ?></button>
                                <form method="post" action="<?= e(route('admin.checklists.items.destroy', ['item_id' => $item['id']])) ?>" data-preserve-scroll="1">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="Delete this checklist item?"><?= icon('trash') ?></button>
                                </form>
                                <?php elseif ($canForceDelete): ?>
                                    <form method="post" action="<?= e(route('admin.checklists.items.force_destroy', ['item_id' => $item['id']])) ?>" data-preserve-scroll="1">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-danger"
                                                data-confirm="FORCE DELETE checklist item '<?= e((string) $item['code']) ?>'? This also deletes every inspection answer that references it. This cannot be undone."
                                                aria-label="Force delete item"><?= icon('trash') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php
            endforeach;
        };
        ?>

        <?php foreach ($groups as $group): ?>
            <?php $rows = $itemsByGroup[(int) $group['id']] ?? []; ?>
            <h3 class="h6 mt-3 mb-2"><?= icon('check-square') ?> <?= e((string) $group['name']) ?></h3>
            <?php if ($rows === []): ?>
                <p class="small text-secondary">No items in this group yet.</p>
            <?php else: ?>
                <?php $renderItems($rows); ?>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($ungrouped !== []): ?>
            <h3 class="h6 mt-3 mb-2"><?= icon('check-square') ?> Ungrouped</h3>
            <?php $renderItems($ungrouped); ?>
        <?php endif; ?>

        <?php if ($editable): ?>
            <hr class="my-4">
            <h3 class="h6 mb-3">Add item</h3>
            <form method="post" action="<?= e(route('admin.checklists.items.store')) ?>" id="checklist-item-form" novalidate data-preserve-scroll="1">
                <?= csrf_field() ?>
                <input type="hidden" name="template_id" value="<?= e((string) $template['id']) ?>">
                <input type="hidden" name="item_id" value="">

                <div class="row g-3">
                    <div class="col-md-3">
                        <label for="item_code" class="form-label">Item code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="item_code" name="code" maxlength="40"
                               value="<?= e((string) ($old['code'] ?? '')) ?>" required pattern="[A-Z0-9_-]+"
                               placeholder="e.g. PC-01">
                    </div>
                    <div class="col-md-3">
                        <label for="item_group_id" class="form-label">Group</label>
                        <select class="form-select" id="item_group_id" name="group_id">
                            <option value="0">— Ungrouped —</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= e((string) $group['id']) ?>"><?= e((string) $group['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="item_response_type" class="form-label">Response type</label>
                        <select class="form-select" id="item_response_type" name="response_type">
                            <option value="yes_no">Yes / No</option>
                            <option value="yes_no_na">Yes / No / N.A.</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="item_is_active" class="form-label">Active</label>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="item_is_active"
                                   name="is_active" value="1" checked>
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="item_prompt" class="form-label">Prompt <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="item_prompt" name="prompt" rows="2" required
                                  maxlength="2000" placeholder="What must the inspector check?"><?= e((string) ($old['prompt'] ?? '')) ?></textarea>
                    </div>
                    <div class="col-12">
                        <label for="item_help_text" class="form-label">Help text</label>
                        <input type="text" class="form-control" id="item_help_text" name="help_text"
                               maxlength="1000" placeholder="Optional guidance for inspectors">
                    </div>

                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="item_is_mandatory"
                                   name="is_mandatory" value="1" checked>
                            <label class="form-check-label" for="item_is_mandatory">Mandatory</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="item_requires_damage_on_no"
                                   name="requires_damage_on_no" value="1" checked>
                            <label class="form-check-label" for="item_requires_damage_on_no">Require damage note on “No”</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="item_allows_extra_damage"
                                   name="allows_extra_damage" value="1" checked>
                            <label class="form-check-label" for="item_allows_extra_damage">Allow extra damage entries</label>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-primary" id="checklist-item-submit"><?= icon('plus') ?> <span>Add item</span></button>
                    <button type="button" class="btn btn-outline-secondary" id="checklist-item-cancel"
                            data-checklist-cancel-item hidden>Cancel edit</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
