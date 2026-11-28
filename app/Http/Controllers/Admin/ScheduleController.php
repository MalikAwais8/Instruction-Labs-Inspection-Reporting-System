<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssignmentRepository;
use App\Models\BlockRepository;
use App\Models\ChecklistRepository;
use App\Models\LabRepository;
use App\Models\ScheduleRepository;
use App\Services\AdminDeletionService;
use App\Services\AdminForceDeleteService;
use App\Services\AuditService;
use App\Services\SchedulingService;
use App\Services\UserVisibilityService;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

final class ScheduleController extends Controller
{
    private ScheduleRepository $schedules;

    private ChecklistRepository $checklists;

    private BlockRepository $blocks;

    private LabRepository $labs;

    private UserVisibilityService $visibility;

    private SchedulingService $scheduler;

    public function __construct()
    {
        $this->schedules = new ScheduleRepository();
        $this->checklists = new ChecklistRepository();
        $this->blocks = new BlockRepository();
        $this->labs = new LabRepository();
        $this->visibility = new UserVisibilityService();
        $this->scheduler = new SchedulingService();
    }

    public function index()
    {
        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $result = $this->schedules->paginate($perPage, ($page - 1) * $perPage);

        return $this->view('admin/schedules/index', [
            'title'     => 'Inspection Schedules',
            'items'     => $result['items'],
            'paginator' => new Paginator($result['items'], (int) $result['total'], $perPage, $page),
            'total'     => (int) $result['total'],
        ]);
    }

    public function create()
    {
        $templates = $this->checklists->paginateTemplates([], 100, 0)['items'];

        return $this->view('admin/schedules/create', [
            'title'     => 'Create Schedule',
            'templates' => $templates,
        ]);
    }

    public function store()
    {
        $name = trim((string) $this->post('name', ''));
        $templateId = (int) $this->post('template_id', 0);

        if ($name === '' || $templateId <= 0) {
            Session::flash('error', 'Schedule name and checklist template are required.');
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.schedules.create');
        }

        $generationWeeks = max(1, min(4, (int) $this->post('generation_weeks', 1)));

        $id = $this->schedules->create([
            'name'             => $name,
            'description'      => trim((string) $this->post('description', '')) ?: null,
            'template_id'      => $templateId,
            'timezone'         => (string) $this->post('timezone', 'Asia/Karachi'),
            'cycle_type'       => 'weekly_fixed',
            'generation_weeks' => $generationWeeks,
            'active_from'      => $this->post('active_from') ?: gmdate('Y-m-d'),
            'active_to'   => $this->post('active_to') ?: null,
            'is_active'   => $this->post('is_active') ? 1 : 0,
            'notes'       => trim((string) $this->post('notes', '')) ?: null,
            'created_by'  => $this->userId(),
        ]);

        AuditService::log('schedules.created', 'schedule', (string) $id, 'Created schedule ' . $name, ['generation_weeks' => $generationWeeks]);

        Session::flash('success', 'Schedule created.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function show()
    {
        $id = $this->intParam('id');
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            throw new HttpException(404, 'Schedule not found.');
        }

        $slots = $this->schedules->slots($id);
        $scheduleLabs = $this->schedules->labs($id);
        $labs = $this->labs->allSelectable();
        $users = $this->visibility->visible((int) $this->userId(), true);
        $templates = $this->checklists->paginateTemplates([], 100, 0)['items'];

        $timezone = new \DateTimeZone((string) ($schedule['timezone'] ?? 'Asia/Karachi'));
        $today = new \DateTimeImmutable('now', $timezone);
        $anchor = SchedulingService::generationAnchor($schedule, $today);

        // Preview the exact week generation will use. The week starts on the
        // weekday of Active from (Monday by default), so a Friday start no
        // longer shows the previous Monday-Sunday week.
        $weekStart = SchedulingService::weekStartDay($schedule);
        $weekdayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        $weekdayOptions = [];

        foreach ($weekdayNames as $number => $name) {
            $dayOffset = ($number - $weekStart + 7) % 7;
            $weekdayOptions[$number] = [
                'value'     => $number,
                'label'     => $name,
                'next_date' => $anchor->modify('+' . $dayOffset . ' days')->format('Y-m-d'),
            ];
        }

        // Show weekdays in calendar order, not Monday-first order. Keys stay
        // weekday numbers so existing slots can still look up their label/date.
        $weekdayOptions = self::sortWeekdayOptionsByDate($weekdayOptions);
        $slots = self::sortSlotsByNextDate($slots, $weekdayOptions);

        $executiveDate = (string) ($schedule['active_from'] ?? '');
        if ($executiveDate === '' || $executiveDate < gmdate('Y-m-d')) {
            $executiveDate = gmdate('Y-m-d');
        }
        $usersById = [];
        foreach ($users as $u) {
            $usersById[(int) $u['id']] = (string) $u['full_name'];
        }
        $labOptions = [];
        $assignments = new AssignmentRepository();
        foreach ($labs as $lab) {
            $execId = $assignments->executiveForLab((int) $lab['id'], $executiveDate);
            $labOptions[] = [
                'id'             => (int) $lab['id'],
                'label'          => $lab['code'] . ' - ' . $lab['name'],
                'executive_id'   => $execId,
                'executive_name' => $execId !== null ? ($usersById[$execId] ?? ('#' . $execId)) : null,
            ];
        }

        return $this->view('admin/schedules/show', [
            'title'           => 'Schedule: ' . $schedule['name'],
            'schedule'        => $schedule,
            'slots'           => $slots,
            'scheduleLabs'    => $scheduleLabs,
            'labs'            => $labs,
            'labOptions'      => $labOptions,
            'users'           => $users,
            'templates'       => $templates,
            'weekdayOptions'  => $weekdayOptions,
            'generationAnchor' => $anchor->format('Y-m-d'),
        ]);
    }

    public function storeSlot()
    {
        $id = $this->intParam('id');
        if ($this->schedules->find($id) === null) {
            Session::flash('error', 'Schedule not found.');

            return $this->redirect('admin.schedules.index');
        }

        $times = $this->normalizedSlotTimes(
            (string) $this->post('opens_at', (string) config('app.business_hours.opens')),
            (string) $this->post('due_at', (string) config('app.business_hours.due'))
        );
        if ($times === null) {
            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }
        [$opensAt, $dueAt] = $times;

        $slotNo = max(1, min(255, (int) $this->post('slot_no', 1)));
        $weekday = max(1, min(7, (int) $this->post('weekday', 1)));
        if ($this->schedules->findSlotConflict($id, $slotNo, $weekday) !== null) {
            Session::flash('error', 'A slot with this number and weekday already exists. Edit the existing slot instead.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $this->schedules->createSlot([
            'schedule_id' => $id,
            'slot_no'     => $slotNo,
            'weekday'     => $weekday,
            'label'       => trim((string) $this->post('label', '')),
            'opens_at'    => $opensAt,
            'due_at'      => $dueAt,
            'sort_order'  => (int) $this->post('sort_order', 0),
            'is_active'   => 1,
        ]);

        Session::flash('success', 'Slot added.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    /**
     * Normalise and validate a slot's time window against university hours.
     *
     * @return array{0:string,1:string}|null [opens, due], or null after flashing an error
     */
    private function normalizedSlotTimes(string $opensAt, string $dueAt): ?array
    {
        $opensAt = trim($opensAt);
        $dueAt = trim($dueAt);
        if (preg_match('/^\d{2}:\d{2}$/', $opensAt)) {
            $opensAt .= ':00';
        }
        if (preg_match('/^\d{2}:\d{2}$/', $dueAt)) {
            $dueAt .= ':00';
        }

        $timePattern = '/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/';
        $earliest = (string) config('app.business_hours.opens') . ':00';
        $latest = (string) config('app.business_hours.due') . ':00';
        if (!preg_match($timePattern, $opensAt) || !preg_match($timePattern, $dueAt)
            || strcmp($opensAt, $dueAt) >= 0
            || strcmp($opensAt, $earliest) < 0
            || strcmp($dueAt, $latest) > 0
        ) {
            Session::flash('error', 'Slot times must be between ' . substr($earliest, 0, 5) . ' and ' . substr($latest, 0, 5) . ', with Due after Opens.');

            return null;
        }

        return [$opensAt, $dueAt];
    }

    public function updateSlot()
    {
        $id = $this->intParam('id');
        $slotId = $this->intParam('slotId');

        $slot = $this->schedules->findSlot($slotId);
        if ($slot === null || (int) ($slot['schedule_id'] ?? 0) !== $id) {
            Session::flash('error', 'Slot not found.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $times = $this->normalizedSlotTimes(
            (string) $this->post('opens_at', substr((string) ($slot['opens_at'] ?? ''), 0, 5)),
            (string) $this->post('due_at', substr((string) ($slot['due_at'] ?? ''), 0, 5))
        );
        if ($times === null) {
            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }
        [$opensAt, $dueAt] = $times;

        $slotNo = max(1, min(255, (int) $this->post('slot_no', (int) ($slot['slot_no'] ?? 1))));
        $weekday = max(1, min(7, (int) $this->post('weekday', (int) ($slot['weekday'] ?? 1))));
        $label = trim((string) $this->post('label', (string) ($slot['label'] ?? '')));
        if ($label === '') {
            Session::flash('error', 'Slot label is required.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        if ($this->schedules->findSlotConflict($id, $slotNo, $weekday, $slotId) !== null) {
            Session::flash('error', 'Another slot already uses this number and weekday.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $after = [
            'slot_no'  => $slotNo,
            'weekday'  => $weekday,
            'label'    => $label,
            'opens_at' => $opensAt,
            'due_at'   => $dueAt,
        ];
        $this->schedules->updateSlot($slotId, $after + ['sort_order' => (int) ($slot['sort_order'] ?? 0)]);

        AuditService::log('schedules.slot_updated', 'schedule_slot', (string) $slotId, 'Updated slot "' . $label . '" for schedule #' . $id, ['before' => $slot, 'after' => $after]);
        Session::flash('success', 'Slot updated. Generate requirements again to move its window and remove any stale generated period for this week.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function addLab()
    {
        $id = $this->intParam('id');
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            Session::flash('error', 'Schedule not found.');

            return $this->redirect('admin.schedules.index');
        }

        $assignmentDate = (string) ($schedule['active_from'] ?? '');
        if ($assignmentDate === '' || $assignmentDate < gmdate('Y-m-d')) {
            $assignmentDate = gmdate('Y-m-d');
        }

        // The executive comes from Assignments; do not ask for it twice.
        $assignments = new AssignmentRepository();

        if ($this->post('all_labs') === '1') {
            $labs = $this->labs->allSelectable();
            $added = 0;
            $alreadyTargeted = 0;
            $withExecutive = 0;
            $withoutExecutive = 0;

            foreach ($labs as $lab) {
                $labId = (int) ($lab['id'] ?? 0);
                if ($labId <= 0) {
                    continue;
                }
                if ($this->schedules->findScheduleLabByLab($id, $labId) !== null) {
                    $alreadyTargeted++;
                    continue;
                }

                $executiveId = $assignments->executiveForLab($labId, $assignmentDate);
                $this->schedules->addLab([
                    'schedule_id'      => $id,
                    'lab_id'           => $labId,
                    'assigned_exec_id' => $executiveId,
                ]);
                $added++;
                if ($executiveId !== null) {
                    $withExecutive++;
                } else {
                    $withoutExecutive++;
                }
            }

            AuditService::log('schedules.labs_bulk_added', 'schedule', (string) $id, 'Targeted all labs for schedule #' . $id, [
                'added'             => $added,
                'already_targeted'  => $alreadyTargeted,
                'with_executive'    => $withExecutive,
                'without_executive' => $withoutExecutive,
            ]);

            if ($added === 0) {
                Session::flash('info', $alreadyTargeted > 0
                    ? 'All created labs are already targeted by this schedule.'
                    : 'No labs are available to target yet.');
            } else {
                $message = 'Added ' . $added . ' lab' . ($added === 1 ? '' : 's') . ' to the schedule.';
                if ($alreadyTargeted > 0) {
                    $message .= ' ' . $alreadyTargeted . ' already targeted and were skipped.';
                }
                if ($withoutExecutive > 0) {
                    $message .= ' ' . $withoutExecutive . ' have no active assignment; assign executives in Assignments to set them.';
                } elseif ($withExecutive > 0) {
                    $message .= ' Executives were inherited from Assignments.';
                }
                Session::flash('success', $message);
            }

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $labId = (int) $this->post('lab_id', 0);
        if ($labId <= 0) {
            Session::flash('error', 'Choose a lab or select “Target all labs”.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $executiveId = $assignments->executiveForLab($labId, $assignmentDate);

        $this->schedules->addLab([
            'schedule_id'      => $id,
            'lab_id'           => $labId,
            'assigned_exec_id' => $executiveId,
        ]);

        Session::flash('success', $executiveId !== null
            ? 'Lab added to schedule. Executive inherited from Assignments.'
            : 'Lab added to schedule. No active assignment found for this lab; assign one in Assignments to set an executive.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function removeLab()
    {
        $id = $this->intParam('id');
        $scheduleLabId = $this->intParam('scheduleLabId');

        $this->schedules->removeLab($scheduleLabId);

        Session::flash('success', 'Lab removed from schedule.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function generate()
    {
        $id = $this->intParam('id');
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            Session::flash('error', 'Schedule not found.');

            return $this->redirect('admin.schedules.index');
        }

        $weeks = max(1, min(4, (int) ($schedule['generation_weeks'] ?? 1)));
        $range = match ($weeks) {
            2       => 'two_weeks',
            3       => 'three_weeks',
            4       => 'month',
            default => 'current_week',
        };
        $label = match ($weeks) {
            2       => '2 weeks from the schedule start week',
            3       => '3 weeks from the schedule start week',
            4       => '4 weeks from the schedule start week (about a month)',
            default => 'the schedule start week only',
        };

        try {
            $summary = [];
            $count = $this->scheduler->generatePeriods($id, $range, $summary);

            $message = 'Generated ' . $count . ' inspection requirement entries for ' . $label . ' (existing items are not duplicated).';
            $removed = (int) ($summary['removed'] ?? 0);
            $superseded = (int) ($summary['superseded'] ?? 0);
            if ($removed > 0 || $superseded > 0) {
                $parts = [];
                if ($removed > 0) {
                    $parts[] = $removed . ' stale generated period' . ($removed === 1 ? '' : 's') . ' removed';
                }
                if ($superseded > 0) {
                    $parts[] = $superseded . ' period' . ($superseded === 1 ? '' : 's') . ' archived because inspections had already been submitted';
                }
                $message .= ' Reconciled ' . implode(' and ', $parts) . '.';
            }
            $skipped = $summary['skipped_past'] ?? [];
            if ($skipped !== []) {
                $preview = array_slice($skipped, 0, 3);
                $message .= ' Skipped ' . count($skipped) . ' inspection window(s) that have already closed (' . implode(', ', $preview) . ').';
                if (count($skipped) > 3) {
                    $message .= ' (+' . (count($skipped) - 3) . ' more)';
                }
                $message .= ' Generation begins at the schedule start week; increase the generation window or move “Active from” forward to include future weeks.';
            }

            Session::flash($count > 0 || $skipped !== [] || $removed > 0 || $superseded > 0 ? 'success' : 'info', $message);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function update()
    {
        $id = $this->intParam('id');
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            Session::flash('error', 'Schedule not found.');

            return $this->redirect('admin.schedules.index');
        }

        $name = trim((string) $this->post('name', (string) $schedule['name']));
        if ($name === '') {
            Session::flash('error', 'Schedule name is required.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $this->schedules->update($id, [
            'name'        => $name,
            'description' => trim((string) $this->post('description', (string) ($schedule['description'] ?? ''))) ?: null,
            'template_id' => (int) $this->post('template_id', (int) $schedule['template_id']),
            'timezone'         => (string) $this->post('timezone', (string) ($schedule['timezone'] ?? 'Asia/Karachi')),
            'generation_weeks' => max(1, min(4, (int) $this->post('generation_weeks', (int) ($schedule['generation_weeks'] ?? 1)))),
            'active_from'      => $this->post('active_from') ?: ($schedule['active_from'] ?? gmdate('Y-m-d')),
            'active_to'   => $this->post('active_to') ?: null,
            'is_active'   => $this->post('is_active') ? 1 : 0,
            'notes'       => trim((string) $this->post('notes', (string) ($schedule['notes'] ?? ''))) ?: null,
        ]);

        AuditService::log('schedules.updated', 'schedule', (string) $id, 'Updated schedule ' . $name, ['generation_weeks' => max(1, min(4, (int) $this->post('generation_weeks', (int) ($schedule['generation_weeks'] ?? 1))))]);

        Session::flash('success', 'Schedule updated.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            Session::flash('error', 'Schedule not found.');

            return $this->redirect('admin.schedules.index');
        }

        $check = AdminDeletionService::forSchedule($id);
        if (!$check['deletable']) {
            Session::flash('error', AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        try {
            $this->schedules->delete($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot delete schedule due to database constraints. ' . AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        AuditService::log('schedules.deleted', 'schedule', (string) $id, 'Deleted schedule ' . ($schedule['name'] ?? ''));

        Session::flash('success', 'Schedule deleted.');

        return $this->redirect('admin.schedules.index');
    }

    public function destroySlot()
    {
        $id = $this->intParam('id');
        $slotId = $this->intParam('slotId');

        $slot = $this->schedules->findSlot($slotId);
        if ($slot === null || (int) ($slot['schedule_id'] ?? 0) !== $id) {
            Session::flash('error', 'Slot not found.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $check = AdminDeletionService::forScheduleSlot($slotId);
        if (!$check['deletable']) {
            Session::flash('error', AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        try {
            $this->schedules->deleteSlot($slotId);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot delete slot due to database constraints. ' . AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        AuditService::log('schedules.slot_deleted', 'schedule_slot', (string) $slotId, 'Deleted slot from schedule #' . $id, ['slot' => $slot]);
        Session::flash('success', 'Slot deleted.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function forceDestroy()
    {
        $id = $this->intParam('id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a schedule.');
        }

        $schedule = $this->schedules->find($id);
        if ($schedule === null) {
            Session::flash('error', 'Schedule not found.');

            return $this->redirect('admin.schedules.index');
        }

        try {
            $counts = AdminForceDeleteService::schedule($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        AuditService::log('schedules.force_deleted', 'schedule', (string) $id, 'Force-deleted schedule ' . ($schedule['name'] ?? '') . ' and dependent data', ['schedule' => $schedule, 'deleted' => $counts]);
        Session::flash('success', sprintf(
            'Force-deleted schedule "%s" and its dependent data (periods: %d, inspections: %d, damage reports: %d, slots: %d).',
            (string) ($schedule['name'] ?? ''),
            (int) ($counts['periods'] ?? 0),
            (int) ($counts['inspections'] ?? 0),
            (int) ($counts['damage_reports'] ?? 0),
            (int) ($counts['slots'] ?? 0)
        ));

        return $this->redirect('admin.schedules.index');
    }

    public function forceDestroySlot()
    {
        $id = $this->intParam('id');
        $slotId = $this->intParam('slotId');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a schedule slot.');
        }

        $slot = $this->schedules->findSlot($slotId);
        if ($slot === null || (int) ($slot['schedule_id'] ?? 0) !== $id) {
            Session::flash('error', 'Slot not found.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        try {
            $counts = AdminForceDeleteService::scheduleSlot($slotId);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        AuditService::log('schedules.slot_force_deleted', 'schedule_slot', (string) $slotId, 'Force-deleted slot from schedule #' . $id . ' and dependent data', ['slot' => $slot, 'deleted' => $counts]);
        Session::flash('success', sprintf(
            'Force-deleted slot "%s" and its dependent data (periods: %d, inspections: %d, damage reports: %d).',
            (string) ($slot['label'] ?? ('#' . $slotId)),
            (int) ($counts['periods'] ?? 0),
            (int) ($counts['inspections'] ?? 0),
            (int) ($counts['damage_reports'] ?? 0)
        ));

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    public function toggleSlot()
    {
        $id = $this->intParam('id');
        $slotId = $this->intParam('slotId');

        $slot = $this->schedules->findSlot($slotId);
        if ($slot === null || (int) ($slot['schedule_id'] ?? 0) !== $id) {
            Session::flash('error', 'Slot not found.');

            return $this->redirect('admin.schedules.show', ['id' => $id]);
        }

        $newActive = ((int) ($slot['is_active'] ?? 0) === 1) ? false : true;
        $this->schedules->setSlotActive($slotId, $newActive);
        AuditService::log('schedules.slot_toggled', 'schedule_slot', (string) $slotId, ($newActive ? 'Activated' : 'Deactivated') . ' slot for schedule #' . $id, ['is_active' => $newActive]);
        Session::flash('success', $newActive ? 'Slot activated.' : 'Slot deactivated. It will be excluded from future period generation.');

        return $this->redirect('admin.schedules.show', ['id' => $id]);
    }

    /**
     * Sort weekday choices by their next calendar date while preserving the
     * weekday-number keys used by the slot table.
     *
     * @param array<int,array<string,mixed>> $options
     * @return array<int,array<string,mixed>>
     */
    private static function sortWeekdayOptionsByDate(array $options): array
    {
        uasort($options, static function (array $a, array $b): int {
            $byDate = strcmp((string) ($a['next_date'] ?? ''), (string) ($b['next_date'] ?? ''));

            return $byDate !== 0 ? $byDate : ((int) ($a['value'] ?? 0) <=> (int) ($b['value'] ?? 0));
        });

        return $options;
    }

    /**
     * Order existing slots by the date they will next occur.
     *
     * @param array<int,array<string,mixed>> $slots
     * @param array<int,array<string,mixed>> $weekdayOptions
     * @return array<int,array<string,mixed>>
     */
    private static function sortSlotsByNextDate(array $slots, array $weekdayOptions): array
    {
        usort($slots, static function (array $a, array $b) use ($weekdayOptions): int {
            $weekdayA = (int) ($a['weekday'] ?? 0);
            $weekdayB = (int) ($b['weekday'] ?? 0);
            $dateA = (string) ($weekdayOptions[$weekdayA]['next_date'] ?? '');
            $dateB = (string) ($weekdayOptions[$weekdayB]['next_date'] ?? '');

            $byDate = strcmp($dateA, $dateB);
            if ($byDate !== 0) {
                return $byDate;
            }

            $byOpen = strcmp((string) ($a['opens_at'] ?? ''), (string) ($b['opens_at'] ?? ''));

            return $byOpen !== 0
                ? $byOpen
                : ((int) ($a['slot_no'] ?? 0) <=> (int) ($b['slot_no'] ?? 0));
        });

        return $slots;
    }
}
