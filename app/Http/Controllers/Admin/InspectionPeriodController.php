<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminDeletionService;
use App\Services\AdminForceDeleteService;
use App\Services\AuditService;
use App\Services\SchedulingService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

final class InspectionPeriodController extends Controller
{
    public function index()
    {
        SchedulingService::refreshRequirementStatuses();

        $scheduleId = (int) $this->query('schedule_id', 0);

        $showSuperseded = $this->query('show_superseded') === '1';
        $where = $showSuperseded ? '1 = 1' : 'p.superseded_at IS NULL';
        $params = [];
        if ($scheduleId > 0) {
            $where .= ' AND p.schedule_id = :schedule_id';
            $params['schedule_id'] = $scheduleId;
        }

        $total = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM inspection_periods p
             JOIN inspection_schedules sch ON sch.id = p.schedule_id
             JOIN schedule_slots sl ON sl.id = p.slot_id
             WHERE ' . $where,
            $params
        );
        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $periods = Database::fetchAll(
            'SELECT p.*, sch.name AS schedule_name, sl.slot_no, sl.weekday, sl.label AS slot_label,
                    (SELECT COUNT(*) FROM inspection_requirements r WHERE r.period_id = p.id) AS requirement_count,
                    (SELECT COUNT(*) FROM inspections i WHERE i.period_id = p.id) AS inspection_count,
                    (SELECT COUNT(*) FROM damage_reports dr INNER JOIN inspections i2 ON i2.id = dr.inspection_id WHERE i2.period_id = p.id) AS damage_count
             FROM inspection_periods p
             JOIN inspection_schedules sch ON sch.id = p.schedule_id
             JOIN schedule_slots sl ON sl.id = p.slot_id
             WHERE ' . $where . '
             ORDER BY p.opens_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        $queryString = http_build_query(array_filter([
            'schedule_id'    => $scheduleId > 0 ? $scheduleId : '',
            'show_superseded' => $showSuperseded ? '1' : '',
        ], static fn ($value) => $value !== ''));
        $schedules = Database::fetchAll('SELECT id, name FROM inspection_schedules ORDER BY name');

        return $this->view('admin/inspection-periods/index', [
            'title'          => 'Inspection Periods',
            'periods'        => $periods,
            'schedules'      => $schedules,
            'scheduleId'     => $scheduleId,
            'showSuperseded' => $showSuperseded,
            'paginator'      => new Paginator($periods, $total, $perPage, $page),
            'queryString'    => $queryString,
        ]);
    }

    /**
     * Delete several generated periods at once. Every id is checked with the
     * same constraint rules as the single-row actions, so bulk deletion cannot
     * bypass inspection-history protection.
     */
    public function bulk()
    {
        $action = (string) $this->post('bulk_action', '');
        $ids = $this->post('ids', []);
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($value) => $value > 0)));

        $redirectParams = [];
        $scheduleId = max(0, (int) $this->post('schedule_id', 0));
        if ($scheduleId > 0) {
            $redirectParams['schedule_id'] = $scheduleId;
        }
        if ($this->post('show_superseded') === '1') {
            $redirectParams['show_superseded'] = 1;
        }

        if ($action === '' || $ids === []) {
            Session::flash('error', 'Select at least one inspection period and choose a bulk action.');

            return $this->redirect('admin.inspection_periods.index', $redirectParams);
        }

        if (!in_array($action, ['delete', 'force_delete'], true)) {
            Session::flash('error', 'Invalid bulk action.');

            return $this->redirect('admin.inspection_periods.index', $redirectParams);
        }

        if ($action === 'force_delete' && !$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete generated inspection periods.');
        }

        $done = 0;
        $skipped = 0;
        $reasons = [];
        $inspections = 0;
        $damageReports = 0;

        foreach ($ids as $id) {
            $period = Database::fetchOne('SELECT id, period_label, schedule_id FROM inspection_periods WHERE id = :id', ['id' => $id]);
            if ($period === null) {
                $skipped++;
                continue;
            }

            $label = (string) ($period['period_label'] ?? '#' . $id);

            try {
                Database::transaction(function () use (
                    $action,
                    $id,
                    $label,
                    $period,
                    &$done,
                    &$skipped,
                    &$reasons,
                    &$inspections,
                    &$damageReports
                ): void {
                    if ($action === 'delete') {
                        $check = AdminDeletionService::forPeriod($id);
                        if (!$check['deletable']) {
                            $skipped++;
                            $reasons[] = $label . ': ' . AdminDeletionService::formatExplanation($check);

                            return;
                        }

                        Database::execute('DELETE FROM inspection_periods WHERE id = :id', ['id' => $id]);
                        AuditService::log(
                            'inspection_periods.deleted',
                            'inspection_period',
                            (string) $id,
                            'Deleted inspection period ' . $label,
                            ['bulk' => true, 'period' => $period]
                        );
                        $done++;

                        return;
                    }

                    $counts = AdminForceDeleteService::period($id);
                    $inspections += (int) ($counts['inspections'] ?? 0);
                    $damageReports += (int) ($counts['damage_reports'] ?? 0);
                    AuditService::log(
                        'inspection_periods.force_deleted',
                        'inspection_period',
                        (string) $id,
                        'Force-deleted inspection period ' . $label,
                        ['bulk' => true, 'period' => $period, 'deleted' => $counts]
                    );
                    $done++;
                });
            } catch (\Throwable $e) {
                $skipped++;
                $reasons[] = $label . ': ' . $e->getMessage();
            }
        }

        $verb = $action === 'delete' ? 'deleted' : 'force-deleted';
        $message = $done . ' inspection period(s) ' . $verb . '.';
        if ($action === 'force_delete' && $done > 0) {
            $message .= sprintf(' Removed %d inspection(s) and %d linked damage report(s).', $inspections, $damageReports);
        }
        if ($skipped > 0) {
            $message .= ' ' . $skipped . ' skipped.';
            if ($reasons !== []) {
                $message .= ' Details: ' . implode(' | ', array_slice($reasons, 0, 3));
                if (count($reasons) > 3) {
                    $message .= ' (+' . (count($reasons) - 3) . ' more)';
                }
            }
        }

        Session::flash($done > 0 ? 'success' : 'error', $message);

        return $this->redirect('admin.inspection_periods.index', $redirectParams);
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $period = Database::fetchOne('SELECT * FROM inspection_periods WHERE id = :id', ['id' => $id]);
        if ($period === null) {
            Session::flash('error', 'Inspection period not found.');

            return $this->redirect('admin.inspection_periods.index');
        }

        $check = AdminDeletionService::forPeriod($id);
        if (!$check['deletable']) {
            Session::flash('error', AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.inspection_periods.index', ['schedule_id' => (int) $period['schedule_id']]);
        }

        try {
            Database::execute('DELETE FROM inspection_periods WHERE id = :id', ['id' => $id]);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot delete period due to database constraints. ' . AdminDeletionService::formatExplanation($check));

            return $this->redirect('admin.inspection_periods.index', ['schedule_id' => (int) $period['schedule_id']]);
        }

        AuditService::log('inspection_periods.deleted', 'inspection_period', (string) $id, 'Deleted inspection period ' . ($period['period_label'] ?? '#' . $id), ['period' => $period]);
        Session::flash('success', 'Inspection period deleted. Its generated requirements were removed as well.');

        return $this->redirect('admin.inspection_periods.index', ['schedule_id' => (int) $period['schedule_id']]);
    }

    public function forceDestroy()
    {
        $id = $this->intParam('id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete generated inspection periods.');
        }

        $period = Database::fetchOne('SELECT * FROM inspection_periods WHERE id = :id', ['id' => $id]);
        if ($period === null) {
            Session::flash('error', 'Inspection period not found.');

            return $this->redirect('admin.inspection_periods.index');
        }

        $scheduleId = (int) $period['schedule_id'];

        try {
            $counts = AdminForceDeleteService::period($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.inspection_periods.index', ['schedule_id' => $scheduleId]);
        }

        AuditService::log('inspection_periods.force_deleted', 'inspection_period', (string) $id, 'Force-deleted inspection period ' . ($period['period_label'] ?? '#' . $id), ['period' => $period, 'deleted' => $counts]);
        Session::flash('success', sprintf(
            'Force-deleted inspection period #%d. Removed %d inspection(s) and %d linked damage report(s); dependent requirements were removed with the period.',
            $id,
            (int) ($counts['inspections'] ?? 0),
            (int) ($counts['damage_reports'] ?? 0)
        ));

        return $this->redirect('admin.inspection_periods.index', ['schedule_id' => $scheduleId]);
    }
}
