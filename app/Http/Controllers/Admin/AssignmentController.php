<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssignmentRepository;
use App\Models\BlockRepository;
use App\Models\LabRepository;
use App\Models\UserRepository;
use App\Services\AssignmentService;
use App\Services\AuditService;
use App\Services\LabSplitService;
use App\Services\UserManagementPolicy;
use App\Services\UserVisibilityService;
use App\Support\Clock;
use App\Support\Database;
use App\Support\Paginator;
use App\Support\Session;

/**
 * User scope assignments (block or lab responsibility).
 */
final class AssignmentController extends Controller
{
    private AssignmentRepository $assignments;

    private UserRepository $users;

    private BlockRepository $blocks;

    private LabRepository $labs;

    private UserManagementPolicy $userPolicy;

    private AssignmentService $assignmentService;

    private UserVisibilityService $visibility;

    public function __construct()
    {
        $this->assignments = new AssignmentRepository();
        $this->users = new UserRepository();
        $this->blocks = new BlockRepository();
        $this->labs = new LabRepository();
        $this->userPolicy = new UserManagementPolicy();
        $this->assignmentService = new AssignmentService($this->assignments);
        $this->visibility = new UserVisibilityService();
    }

    public function index()
    {
        $actorId = $this->userId() ?? 0;
        $visibleUsers = $this->assignableUsers($actorId);
        $visibleIds = array_values(array_map('intval', array_column($visibleUsers, 'id')));
        $requestedUserId = (int) $this->query('user_id', 0);

        $filters = [
            'search'          => trim((string) $this->query('search', '')),
            'user_id'         => $requestedUserId > 0 && in_array($requestedUserId, $visibleIds, true) ? $requestedUserId : 0,
            'assignment_type' => (string) $this->query('assignment_type', ''),
            'status'          => (string) $this->query('status', ''),
            'allowed_user_ids'=> $visibleIds,
        ];

        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $result = $this->assignments->paginate($filters, $perPage, $offset);

        return $this->view('admin/assignments/index', [
            'title'       => 'Assignments',
            'assignments' => $result['items'],
            'paginator'   => new Paginator($result['items'], $result['total'], $perPage, $page),
            'filters'     => $filters,
            'users'       => $visibleUsers,
            'queryString' => http_build_query(array_filter([
                'search'          => $filters['search'],
                'user_id'         => $filters['user_id'] ?: null,
                'assignment_type' => $filters['assignment_type'],
                'status'          => $filters['status'],
            ])),
        ]);
    }

    public function create()
    {
        $splitService = new LabSplitService($this->assignments);

        return $this->view('admin/assignments/create', [
            'title'          => 'Create assignment',
            'users'          => $this->assignableUsers($this->userId() ?? 0),
            'blocks'         => $this->blocks->allActive(),
            'labs'           => $this->labs->allActive(),
            'splitLabs'      => $splitService->eligibleLabs(),
            'splitEligible'  => false,
            'splitThreshold' => $splitService->threshold(),
        ]);
    }

    /**
     * Form for replacing a large quick lab's whole-lab assignment with one row
     * per executive and a consecutive, gap-free PC range.
     */
    public function splitForm()
    {
        $service = new LabSplitService($this->assignments);
        $labId = (int) $this->query('lab_id', 0);
        $lab = null;
        $rows = [];
        $today = Clock::nowLocal()->format('Y-m-d');
        $activeRows = [];

        if ($labId > 0) {
            $candidate = $this->labs->find($labId);
            if ($candidate === null || !$service->supportsSplit($candidate)) {
                Session::flash('error', 'That lab is not eligible for a split assignment. Only quick-mode labs above the configured PC threshold can be split.');
                $labId = 0;
            } else {
                $block = $this->blocks->find((int) ($candidate['block_id'] ?? 0));
                $candidate['block_code'] = (string) ($block['code'] ?? '');
                $candidate['block_name'] = (string) ($block['name'] ?? '');
                $lab = $candidate;
                $pcCount = $service->labPcCount($lab);
                $activeRows = $this->assignments->activeLabRowsForRange($labId, $today, null);
                $ranged = array_values(array_filter($activeRows, static fn (array $row): bool => $row['pc_start'] !== null && $row['pc_end'] !== null));

                if ($ranged !== []) {
                    foreach ($ranged as $row) {
                        $rows[] = [
                            'user_id'  => (string) $row['user_id'],
                            'pc_start' => (string) $row['pc_start'],
                            'pc_end'   => (string) $row['pc_end'],
                        ];
                    }
                } elseif ($activeRows !== []) {
                    $first = $activeRows[0];
                    $rows[] = [
                        'user_id'  => (string) $first['user_id'],
                        'pc_start' => '1',
                        'pc_end'   => (string) $pcCount,
                    ];
                }

                while (count($rows) < 2) {
                    $rows[] = ['user_id' => '', 'pc_start' => '', 'pc_end' => ''];
                }
            }
        }

        return $this->view('admin/assignments/split', [
            'title'       => 'Split lab assignment',
            'labs'        => $service->eligibleLabs(),
            'lab'         => $lab,
            'rows'        => $rows,
            'activeRows'  => $activeRows,
            'threshold'   => $service->threshold(),
            'users'       => $this->assignableUsers($this->userId() ?? 0),
            'today'       => $today,
        ]);
    }

    /**
     * Replace the overlapping active rows for one eligible lab with the
     * submitted PC parts, then propagate the new owners to open work.
     */
    public function splitStore()
    {
        $actorId = $this->userId() ?? 0;
        $labId = (int) $this->post('lab_id', 0);
        $lab = $labId > 0 ? $this->labs->find($labId) : null;
        $service = new LabSplitService($this->assignments);

        if ($lab === null || !$service->supportsSplit($lab)) {
            Session::flash('error', 'Choose an eligible quick-mode lab above the configured PC threshold.');
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.assignments.split');
        }

        $pcCount = $service->labPcCount($lab);
        $from = trim((string) $this->post('effective_from', ''));
        $today = Clock::nowLocal()->format('Y-m-d');
        if ($from === '') {
            $from = $today;
        }
        $to = trim((string) $this->post('effective_to', ''));
        $note = trim((string) $this->post('note', '')) ?: null;

        $postedRows = $this->post('rows', []);
        $postedRows = is_array($postedRows) ? $postedRows : [];
        $rows = [];
        foreach ($postedRows as $postedRow) {
            if (!is_array($postedRow)) {
                continue;
            }
            $userId = (int) ($postedRow['user_id'] ?? 0);
            $start = trim((string) ($postedRow['pc_start'] ?? ''));
            $end = trim((string) ($postedRow['pc_end'] ?? ''));
            if ($userId <= 0 && $start === '' && $end === '') {
                continue;
            }
            $rows[] = [
                'user_id'  => $userId,
                'pc_start' => $start,
                'pc_end'   => $end,
            ];
        }

        $validator = $this->validate(
            ['effective_from' => $from, 'effective_to' => $to],
            ['effective_from' => 'required|date', 'effective_to' => 'date'],
            ['effective_from' => 'Effective from', 'effective_to' => 'Effective to']
        );
        $errors = $validator->fails() ? $validator->errors() : [];
        if ($to !== '' && $to < $from) {
            $errors[] = 'The end date must be on or after the start date.';
        }
        $errors = array_merge($errors, $service->validateSplitRows($rows, $pcCount));

        $allowedUsers = [];
        foreach ($this->assignableUsers($actorId) as $allowedUser) {
            $allowedUsers[(int) $allowedUser['id']] = $allowedUser;
        }
        foreach ($rows as $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }
            $user = $this->users->find($userId);
            if ($user === null || (string) ($user['status'] ?? '') !== 'active') {
                $errors[] = 'Choose active executives for every split row.';
                continue;
            }
            if (!isset($allowedUsers[$userId])) {
                $errors[] = 'One of the selected executives is not available for assignments.';
            }
            $this->userPolicy->assertCanManage($actorId, $userId);
        }

        if ($errors !== []) {
            Session::flash('error', implode(' ', array_values(array_unique($errors))));
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.assignments.split', ['lab_id' => $labId]);
        }

        $result = Database::transaction(function () use ($labId, $lab, $rows, $from, $to, $note, $actorId, $pcCount): array {
            $replacedIds = [];
            foreach ($this->assignments->activeLabRowsForRange($labId, $from, $to !== '' ? $to : null) as $existing) {
                $this->assignments->deactivate((int) $existing['id']);
                $replacedIds[] = (int) $existing['id'];
            }

            $createdIds = [];
            foreach ($rows as $row) {
                $createdIds[] = $this->assignments->create([
                    'user_id'         => (int) $row['user_id'],
                    'assignment_type' => 'lab',
                    'block_id'        => null,
                    'lab_id'          => $labId,
                    'pc_start'        => (int) $row['pc_start'],
                    'pc_end'          => (int) $row['pc_end'],
                    'effective_from'  => $from,
                    'effective_to'    => $to !== '' ? $to : null,
                    'is_active'       => 1,
                    'note'            => $note,
                    'assigned_by'     => $actorId,
                ]);
            }

            $propagation = $this->assignmentService->afterBulkCreate($createdIds, $actorId);

            AuditService::log(
                'assignments.split',
                'lab',
                (string) $labId,
                'Split ' . (string) ($lab['code'] ?? ('lab #' . $labId)) . ' into ' . count($createdIds) . ' PC range assignment(s)',
                [
                    'lab_id'        => $labId,
                    'pc_count'      => $pcCount,
                    'ranges'        => $rows,
                    'replaced_ids'  => $replacedIds,
                    'assignment_ids'=> $createdIds,
                    'propagation'   => $propagation,
                ]
            );

            return [
                'created'       => count($createdIds),
                'replaced'      => count($replacedIds),
                'propagation'   => $propagation,
            ];
        });

        Session::flash(
            'success',
            $result['created'] . ' PC-range assignment(s) created for ' . (string) ($lab['code'] ?? 'the lab')
            . '. ' . $result['replaced'] . ' overlapping assignment(s) were replaced. '
            . (int) ($result['propagation']['requirements'] ?? 0) . ' open requirement(s) updated; submitted inspections were left untouched.'
        );

        return $this->redirect('admin.assignments.index');
    }

    public function store()
    {
        $actorId = $this->userId() ?? 0;
        $userId = (int) $this->post('user_id', 0);
        $blockId = (int) $this->post('block_id', 0);
        $from = (string) $this->post('effective_from', '');
        $to = trim((string) $this->post('effective_to', ''));
        $note = trim((string) $this->post('note', '')) ?: null;

        $postedLabs = $this->post('lab_ids', []);
        if (!is_array($postedLabs)) {
            $postedLabs = $postedLabs !== '' ? [$postedLabs] : [];
        }
        $labIds = [];
        foreach ($postedLabs as $postedLabId) {
            $labId = (int) $postedLabId;
            if ($labId > 0 && !in_array($labId, $labIds, true)) {
                $labIds[] = $labId;
            }
        }

        if ($blockId <= 0 && $labIds === []) {
            Session::flash('error', 'Select at least one lab, or choose a whole block.');
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.assignments.create');
        }

        $validator = $this->validate(
            [
                'user_id'        => $userId,
                'effective_from' => $from,
                'effective_to'   => $to,
            ],
            [
                'user_id'        => 'required|integer',
                'effective_from' => 'required|date',
                'effective_to'   => 'date|different:effective_from',
            ],
            ['user_id' => 'User', 'effective_from' => 'Effective from', 'effective_to' => 'Effective to']
        );

        if ($validator->fails() || $userId === 0) {
            Session::flash('error', $validator->fails()
                ? implode(' ', $validator->errors())
                : 'Choose a user for this assignment.');
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.assignments.create');
        }

        if ($this->users->find($userId) === null) {
            Session::flash('error', 'The selected user does not exist.');

            return $this->redirect('admin.assignments.create');
        }
        if ($this->visibility->clampId($actorId, $userId) !== $userId) {
            Session::flash('error', 'The selected user is not available for assignments.');

            return $this->redirect('admin.assignments.create');
        }

        $this->userPolicy->assertCanManage($actorId, $userId);

        if ($to !== '' && $to < $from) {
            Session::flash('error', 'The end date must be on or after the start date.');
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.assignments.create');
        }

        $extra = [
            'is_active'   => 1,
            'note'        => $note,
            'assigned_by' => $actorId,
        ];

        if ($blockId > 0) {
            if ($this->blocks->find($blockId) === null) {
                Session::flash('error', 'The selected block does not exist.');
                $this->rememberInput($this->request->all());

                return $this->redirect('admin.assignments.create');
            }

            $candidate = [
                'user_id'         => $userId,
                'assignment_type' => 'block',
                'block_id'        => $blockId,
                'lab_id'          => null,
                'effective_from'  => $from,
                'effective_to'    => $to !== '' ? $to : null,
            ];

            if ($this->assignments->hasOverlap($candidate)) {
                Session::flash('error', 'This user already has an overlapping active assignment for that block.');
                $this->rememberInput($this->request->all());

                return $this->redirect('admin.assignments.create');
            }

            $id = Database::transaction(function () use ($candidate, $extra, $actorId, $userId, $blockId): int {
                $id = $this->assignments->create($candidate + $extra);
                $propagation = $this->assignmentService->afterCreate($id, $actorId);

                AuditService::log(
                    'assignments.created',
                    'assignment',
                    (string) $id,
                    'Created block assignment for user #' . $userId,
                    [
                        'user_id'     => $userId,
                        'type'        => 'block',
                        'block_id'    => $blockId,
                        'propagation' => $propagation,
                    ]
                );

                return $id;
            });
            Session::flash('success', 'Block assignment created. All labs in that block are now assigned to this user.');

            return $this->redirect('admin.assignments.index');
        }

        foreach ($labIds as $labId) {
            if ($this->labs->find($labId) === null) {
                Session::flash('error', 'One of the selected labs does not exist.');
                $this->rememberInput($this->request->all());

                return $this->redirect('admin.assignments.create');
            }
        }

        [$createdIds, $skipped, $propagation] = Database::transaction(function () use (
            $labIds,
            $userId,
            $from,
            $to,
            $extra,
            $actorId
        ): array {
            $createdIds = [];
            $skipped = 0;

            foreach ($labIds as $labId) {
                $candidate = [
                    'user_id'         => $userId,
                    'assignment_type' => 'lab',
                    'block_id'        => null,
                    'lab_id'          => $labId,
                    'effective_from'  => $from,
                    'effective_to'    => $to !== '' ? $to : null,
                ];

                if ($this->assignments->hasOverlap($candidate)) {
                    $skipped++;
                    continue;
                }

                $createdIds[] = $this->assignments->create($candidate + $extra);
            }

            if ($createdIds === []) {
                return [[], $skipped, ['schedule_labs' => 0, 'requirements' => 0]];
            }

            $result = $this->assignmentService->afterBulkCreate($createdIds, $actorId);

            AuditService::log(
                'assignments.created',
                'assignment',
                (string) count($createdIds),
                'Created ' . count($createdIds) . ' lab assignment(s) for user #' . $userId,
                [
                    'user_id'     => $userId,
                    'type'        => 'lab',
                    'lab_ids'     => $labIds,
                    'skipped'     => $skipped,
                    'propagation' => $result,
                ]
            );

            return [$createdIds, $skipped, $result];
        });

        if ($createdIds === []) {
            Session::flash('error', 'Every selected lab already has an overlapping active assignment for this user.');
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.assignments.create');
        }

        $created = count($createdIds);
        Session::flash('success', $created . ' lab assignment(s) created.' . ($skipped > 0 ? ' ' . $skipped . ' skipped because of overlapping assignments.' : '') . ' ' . $propagation['requirements'] . ' open requirement(s) updated; submitted inspections were left untouched.');

        return $this->redirect('admin.assignments.index');
    }

    public function edit()
    {
        $assignment = $this->findAllowedAssignment($this->intParam('id'));

        if ($assignment === null) {
            Session::flash('error', 'Assignment not found.');

            return $this->redirect('admin.assignments.index');
        }

        $splitService = new LabSplitService($this->assignments);
        $splitLab = (string) $assignment['assignment_type'] === 'lab' && !empty($assignment['lab_id'])
            ? $this->labs->find((int) $assignment['lab_id'])
            : null;

        return $this->view('admin/assignments/edit', [
            'title'          => 'Edit assignment #' . $assignment['id'],
            'assignment'     => $assignment,
            'users'          => $this->assignableUsers($this->userId() ?? 0),
            'blocks'         => $this->blocks->allActive(),
            'labs'           => $this->labs->allActive(),
            'splitEligible'  => can('assignments.split') && $splitLab !== null && $splitService->supportsSplit($splitLab),
            'splitThreshold' => $splitService->threshold(),
            'history'        => $this->assignmentService->historyForAssignment((int) $assignment['id']),
        ]);
    }

    public function update()
    {
        $id = $this->intParam('id');
        $assignment = $this->findAllowedAssignment($id);

        if ($assignment === null) {
            Session::flash('error', 'Assignment not found.');

            return $this->redirect('admin.assignments.index');
        }

        $actorId = $this->userId() ?? 0;
        $userId = (int) $this->post('user_id', $assignment['user_id']);
        $userChanged = $userId !== (int) $assignment['user_id'];
        $from = (string) $this->post('effective_from', $assignment['effective_from']);
        $to = trim((string) $this->post('effective_to', (string) $assignment['effective_to']));
        $isActive = $this->post('is_active') ? 1 : 0;

        $targetUser = $userId > 0 ? $this->users->find($userId) : null;
        if ($userId <= 0 || $targetUser === null) {
            Session::flash('error', 'Choose a user for this assignment.');

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }
        if ($userChanged && (string) ($targetUser['status'] ?? '') !== 'active') {
            Session::flash('error', 'The selected user is not active.');

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }

        // Both the current and the new executive must stay inside the actor's
        // management scope. findAllowedAssignment() checks the current one.
        $this->userPolicy->assertCanManage($actorId, $userId);
        if ($userChanged) {
            $allowed = [];
            foreach ($this->assignableUsers($actorId) as $allowedUser) {
                $allowed[(int) $allowedUser['id']] = true;
            }
            if (!isset($allowed[$userId])) {
                Session::flash('error', 'The selected user is not available for assignments.');

                return $this->redirect('admin.assignments.edit', ['id' => $id]);
            }
        }

        $postedLabs = $this->post('lab_ids', []);
        if (!is_array($postedLabs)) {
            $postedLabs = $postedLabs !== '' ? [$postedLabs] : [];
        }
        $labId = !empty($postedLabs) ? (int) reset($postedLabs) : (int) ($assignment['lab_id'] ?? 0);
        $labRow = null;
        if ((string) $assignment['assignment_type'] === 'lab') {
            if ($labId <= 0) {
                Session::flash('error', 'Choose a lab for this assignment.');

                return $this->redirect('admin.assignments.edit', ['id' => $id]);
            }
            $labRow = $this->labs->find($labId);
            if ($labRow === null) {
                Session::flash('error', 'The selected lab does not exist.');

                return $this->redirect('admin.assignments.edit', ['id' => $id]);
            }
        }

        $pcStart = trim((string) $this->post('pc_start', (string) ($assignment['pc_start'] ?? '')));
        $pcEnd = trim((string) $this->post('pc_end', (string) ($assignment['pc_end'] ?? '')));
        $hasRange = $pcStart !== '' || $pcEnd !== '';
        if ($hasRange && !can('assignments.split')) {
            Session::flash('error', 'You are not allowed to change a split PC range.');

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }
        $rangeError = null;
        if ($hasRange) {
            if ($labRow === null || $pcStart === '' || $pcEnd === '') {
                $rangeError = 'Enter both the start and end PC, or leave both blank for the whole lab.';
            } elseif (!ctype_digit($pcStart) || !ctype_digit($pcEnd)) {
                $rangeError = 'PC ranges must use whole numbers.';
            } else {
                $split = new LabSplitService($this->assignments);
                if (!$split->supportsSplit($labRow)) {
                    $rangeError = 'PC ranges are only available for quick-mode labs above the configured split threshold.';
                } else {
                    $pcCount = $split->labPcCount($labRow);
                    if ((int) $pcStart < 1 || (int) $pcEnd > $pcCount || (int) $pcStart > (int) $pcEnd) {
                        $rangeError = 'The PC range must be between 1 and ' . $pcCount . ', with the start not after the end.';
                    }
                }
            }
        }

        if ($rangeError !== null) {
            Session::flash('error', $rangeError);

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }

        $validator = $this->validate(
            ['user_id' => $userId, 'effective_from' => $from, 'effective_to' => $to],
            ['user_id' => 'required|integer', 'effective_from' => 'required|date', 'effective_to' => 'date'],
            ['user_id' => 'User', 'effective_from' => 'Effective from', 'effective_to' => 'Effective to']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }

        if ($to !== '' && $to < $from) {
            Session::flash('error', 'The end date must be on or after the start date.');

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }

        $before = $assignment;
        $after = [
            'id'              => $id,
            'user_id'         => $userId,
            'assignment_type' => (string) $assignment['assignment_type'],
            'block_id'        => $assignment['block_id'],
            'lab_id'          => (string) $assignment['assignment_type'] === 'lab' ? $labId : $assignment['lab_id'],
            'pc_start'        => $hasRange ? (int) $pcStart : null,
            'pc_end'          => $hasRange ? (int) $pcEnd : null,
            'effective_from'  => $from,
            'effective_to'    => $to !== '' ? $to : null,
            'is_active'       => $isActive,
        ];

        // Overlap check only applies when the row is (or becomes) active, and
        // must compare against the user this assignment will belong to.
        if ($isActive && $this->assignments->hasOverlap($after, $id)) {
            Session::flash('error', 'These dates overlap another active assignment of this user for the same scope.');

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }
        if ($isActive && $hasRange && $this->assignments->hasRangeOverlap($after, $id)) {
            Session::flash('error', 'These PCs overlap another active assignment for the same lab and dates.');

            return $this->redirect('admin.assignments.edit', ['id' => $id]);
        }

        $propagation = Database::transaction(function () use ($id, $after, $before, $actorId): array {
            $this->assignments->update($id, [
                'user_id'        => $after['user_id'],
                'lab_id'         => $after['lab_id'],
                'pc_start'       => $after['pc_start'],
                'pc_end'         => $after['pc_end'],
                'effective_from' => $after['effective_from'],
                'effective_to'   => $after['effective_to'],
                'is_active'      => $after['is_active'],
                'note'           => trim((string) $this->post('note', '')) ?: null,
            ]);

            $result = $this->assignmentService->afterChange($before, $after, $actorId);

            AuditService::log('assignments.updated', 'assignment', (string) $id, 'Updated assignment #' . $id, [
                'previous_user_id' => (int) $before['user_id'],
                'user_id'          => $after['user_id'],
                'propagation'      => $result,
            ]);

            return $result;
        });

        Session::flash(
            'success',
            'The assignment has been saved. ' . $propagation['requirements']
            . ' open requirement(s) were updated; submitted inspections kept their original inspector.'
        );

        return $this->redirect('admin.assignments.index');
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $assignment = $this->findAllowedAssignment($id);

        if ($assignment === null) {
            Session::flash('error', 'Assignment not found.');

            return $this->redirect('admin.assignments.index');
        }

        $actorId = $this->userId() ?? 0;
        $propagation = Database::transaction(function () use ($id, $assignment, $actorId): array {
            $this->assignments->deactivate($id);
            $result = $this->assignmentService->afterRemoval($assignment, $actorId, 'assignment.deactivated');

            AuditService::log('assignments.deactivated', 'assignment', (string) $id, 'Deactivated assignment #' . $id, [
                'propagation' => $result,
            ]);

            return $result;
        });

        Session::flash('success', 'The assignment has been deactivated. ' . $propagation['requirements'] . ' open requirement(s) were recalculated.');

        return $this->redirect('admin.assignments.index');
    }

    public function delete()
    {
        $id = $this->intParam('id');
        $assignment = $this->findAllowedAssignment($id);

        if ($assignment === null) {
            Session::flash('error', 'Assignment not found.');

            return $this->redirect('admin.assignments.index');
        }

        $check = \App\Services\AdminDeletionService::forAssignment($id);
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.assignments.index');
        }

        $actorId = $this->userId() ?? 0;
        $propagation = Database::transaction(function () use ($id, $assignment, $actorId): array {
            $this->assignments->delete($id);
            $result = $this->assignmentService->afterRemoval($assignment, $actorId, 'assignment.deleted');

            AuditService::log('assignments.deleted', 'assignment', (string) $id, 'Deleted assignment #' . $id, [
                'assignment'  => $assignment,
                'propagation' => $result,
            ]);

            return $result;
        });

        Session::flash('success', 'The assignment has been deleted permanently. ' . $propagation['requirements'] . ' open requirement(s) were recalculated.');

        return $this->redirect('admin.assignments.index');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function assignableUsers(int $actorId): array
    {
        return $this->visibility->visible($actorId, true);
    }

    /**
     * Find an assignment the actor is allowed to work with.
     *
     * @return array<string,mixed>|null
     */
    private function findAllowedAssignment(int $id): ?array
    {
        $assignment = $this->assignments->find($id);

        if ($assignment === null) {
            return null;
        }

        $this->userPolicy->assertCanManage($this->userId() ?? 0, (int) $assignment['user_id']);

        return $assignment;
    }
}
