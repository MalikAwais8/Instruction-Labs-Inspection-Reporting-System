<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InspectionRepository;
use App\Models\ScheduleRepository;
use App\Support\Database;

final class InspectionService
{
    public function __construct(
        private InspectionRepository $inspections = new InspectionRepository(),
        private ScheduleRepository $schedules = new ScheduleRepository()
    ) {
    }

    /**
     * Inspections may only be started/submitted while their scheduled window is open.
     *
     * @param array<string,mixed> $req
     */
    private function assertWindowOpen(array $req): void
    {
        $open = (int) Database::fetchValue(
            'SELECT CASE WHEN p.superseded_at IS NULL AND p.opens_at <= UTC_TIMESTAMP() AND p.closes_at > UTC_TIMESTAMP() THEN 1 ELSE 0 END
               FROM inspection_periods p
              WHERE p.id = :pid',
            ['pid' => (int) ($req['period_id'] ?? 0)]
        );

        if ($open !== 1) {
            throw new \RuntimeException('This inspection window is not open. You can only inspect during the scheduled window; future inspections cannot be submitted early.');
        }
    }

    /**
     * @param array<string,mixed> $req
     */
    private function assertAuthorized(array $req, int $userId, ?array $user, string $action): void
    {
        $assignedExecId = $req['assigned_exec_id'] ?? null;
        $isAssigned = $assignedExecId !== null && (int) $assignedExecId === $userId;
        $canSubmit = $user !== null && PermissionService::has($user, 'inspections.submit');
        $canReinspect = $user !== null && PermissionService::has($user, 'inspections.reinspect');

        if (!$isAssigned && !$canReinspect && !($assignedExecId === null && $canSubmit)) {
            throw new \RuntimeException('You are not authorized to ' . $action . ' this inspection.');
        }
    }

    /**
     * @param array<string,mixed> $req
     * @return array<string,mixed>
     */
    private function scheduleTemplate(array $req): array
    {
        $scheduleId = (int) Database::fetchValue(
            'SELECT schedule_id FROM inspection_periods WHERE id = :pid',
            ['pid' => (int) ($req['period_id'] ?? 0)]
        );
        $templateId = (int) Database::fetchValue(
            'SELECT template_id FROM inspection_schedules WHERE id = :id',
            ['id' => $scheduleId]
        );
        $template = Database::fetchOne('SELECT * FROM checklist_templates WHERE id = :id', ['id' => $templateId]);

        if ($template === null) {
            throw new \RuntimeException('Checklist template not found for this schedule.');
        }

        return ['schedule_id' => $scheduleId, 'template' => $template];
    }

    /**
     * @param array<string,mixed> $req
     * @return array{pc_start:int,pc_end:int,pc_count:int,pc_columns:int,multimedia_count:int}
     */
    private function quickConfig(array $req): array
    {
        $pcCount = (int) ($req['quick_pc_count'] ?? 40);
        $labPcCount = max(1, min(200, $pcCount > 0 ? $pcCount : 40));
        $pcStart = isset($req['pc_start']) && $req['pc_start'] !== null ? (int) $req['pc_start'] : 1;
        $pcEnd = isset($req['pc_end']) && $req['pc_end'] !== null ? (int) $req['pc_end'] : $labPcCount;
        $pcStart = max(1, min($labPcCount, $pcStart));
        $pcEnd = max($pcStart, min($labPcCount, $pcEnd));

        $columns = (int) ($req['quick_pc_columns'] ?? 4);
        // Missing values keep the one-unit default; an explicit zero means the
        // lab genuinely has no multimedia to check.
        $multimediaCount = (int) ($req['quick_multimedia_count'] ?? 1);
        if ($pcStart > 1) {
            // Multimedia is shared lab equipment and belongs to the part that
            // starts at PC 1, never to every executive's PC share.
            $multimediaCount = 0;
        }

        return [
            'pc_start'        => $pcStart,
            'pc_end'          => $pcEnd,
            'pc_count'        => $pcEnd - $pcStart + 1,
            'pc_columns'      => max(1, min(10, $columns > 0 ? $columns : 4)),
            'multimedia_count'=> max(0, min(20, $multimediaCount >= 0 ? $multimediaCount : 1)),
        ];
    }

    /**
     * Resolve the submission that a reinspection replaces. The requirement's
     * submitted_inspection_id is preferred; the latest row is the fallback
     * for older data where that pointer was not kept in sync.
     *
     * @param array<string,mixed> $requirement
     * @return array<string,mixed>|null
     */
    private function reinspectionTarget(array $requirement): ?array
    {
        if ((string) ($requirement['status'] ?? '') !== 'reinspection_required') {
            return null;
        }

        $requirementId = (int) ($requirement['id'] ?? 0);
        $linkedId = (int) ($requirement['submitted_inspection_id'] ?? 0);

        if ($linkedId > 0) {
            $linked = Database::fetchOne(
                'SELECT * FROM inspections WHERE id = :id AND requirement_id = :rid',
                ['id' => $linkedId, 'rid' => $requirementId]
            );
            if ($linked !== null) {
                return $linked;
            }
        }

        return Database::fetchOne(
            'SELECT * FROM inspections WHERE requirement_id = :rid ORDER BY id DESC LIMIT 1',
            ['rid' => $requirementId]
        );
    }

    /**
     * Keep the original answers and reference, but remove the old result from
     * current statistics. The row remains viewable through its own link.
     *
     * @param array<string,mixed>|null $previous
     */
    private function supersedePrevious(?array $previous, int $newInspectionId, string $reference): void
    {
        if ($previous === null) {
            return;
        }

        $previousId = (int) ($previous['id'] ?? 0);
        if ($previousId <= 0) {
            return;
        }

        Database::execute(
            "UPDATE inspections SET status = 'superseded', updated_at = NOW(6)
              WHERE id = :id AND status = 'submitted'",
            ['id' => $previousId]
        );

        AuditService::log(
            'inspections.reinspection.superseded',
            'inspection',
            (string) $previousId,
            'Superseded by reinspection ' . $reference,
            ['reinspection_id' => $newInspectionId],
            'info'
        );
    }

    /**
     * Remember that a result was filed after its slot's due time. The
     * requirement stops being "overdue" once submitted, so the timeliness is
     * captured on the inspection itself.
     *
     * @param array<string,mixed> $requirement
     */
    private function submittedLate(array $requirement): int
    {
        if ((string) ($requirement['status'] ?? '') === 'overdue') {
            return 1;
        }

        $dueAt = trim((string) ($requirement['due_at'] ?? ''));
        if ($dueAt === '') {
            return 0;
        }

        $due = strtotime($dueAt . ' UTC');

        return $due !== false && $due < time() ? 1 : 0;
    }

    public function startInspection(int $requirementId, int $userId, ?array $user = null): array
    {
        $req = $this->inspections->findRequirement($requirementId);
        if ($req === null) {
            throw new \RuntimeException('Inspection requirement not found.');
        }

        $status = (string) ($req['status'] ?? '');
        if (!in_array($status, ['pending', 'overdue', 'reinspection_required'], true)) {
            throw new \RuntimeException('This inspection is not available for submission.');
        }

        $this->assertWindowOpen($req);
        $this->assertAuthorized($req, $userId, $user, 'inspect');

        $loaded = $this->scheduleTemplate($req);
        $mode = ($req['inspection_mode'] ?? 'detailed') === 'quick' ? 'quick' : 'detailed';

        $groups = [];
        $items = [];
        if ($mode === 'detailed') {
            $templateId = (int) ($loaded['template']['id'] ?? 0);
            $groups = Database::fetchAll(
                'SELECT * FROM checklist_item_groups WHERE template_id = :tid ORDER BY sort_order ASC, id ASC',
                ['tid' => $templateId]
            );
            $items = Database::fetchAll(
                'SELECT * FROM checklist_items WHERE template_id = :tid AND is_active = 1 ORDER BY sort_order ASC, id ASC',
                ['tid' => $templateId]
            );
        }

        return [
            'requirement' => $req,
            'template'    => $loaded['template'],
            'groups'      => $groups,
            'items'       => $items,
            'mode'        => $mode,
            'quick'       => $this->quickConfig($req),
        ];
    }

    public function submit(
        int $requirementId,
        int $userId,
        array $answers,
        string $remarks = '',
        ?array $user = null,
        array $quick = []
    ): int {
        $req = $this->inspections->findRequirement($requirementId);
        if ($req === null) {
            throw new \RuntimeException('Requirement not found.');
        }

        $this->assertWindowOpen($req);
        $this->assertAuthorized($req, $userId, $user, 'submit');

        $loaded = $this->scheduleTemplate($req);

        if (($req['inspection_mode'] ?? 'detailed') === 'quick') {
            return $this->submitQuick($req, $loaded, $userId, $remarks, $user, $quick);
        }

        $template = $loaded['template'];
        $items = Database::fetchAll(
            'SELECT * FROM checklist_items WHERE template_id = :tid AND is_active = 1',
            ['tid' => (int) $template['id']]
        );

        $required = [];
        foreach ($items as $item) {
            if ((int) $item['is_mandatory'] === 1) {
                $required[] = (int) $item['id'];
            }
        }

        foreach ($required as $rid) {
            if (!isset($answers[$rid]) || !in_array($answers[$rid], ['yes', 'no', 'na'], true)) {
                throw new \RuntimeException('All mandatory checklist items must be answered.');
            }
        }

        $ref = $this->inspections->generateReference();

        return Database::transaction(function () use ($req, $userId, $answers, $remarks, $template, $items, $loaded, $ref) {
            $locked = Database::fetchOne(
                'SELECT * FROM inspection_requirements WHERE id = :id FOR UPDATE',
                ['id' => (int) $req['id']]
            );
            if ($locked === null) {
                throw new \RuntimeException('Requirement not found.');
            }

            $status = (string) ($locked['status'] ?? '');
            if (!in_array($status, ['pending', 'overdue', 'reinspection_required'], true)) {
                throw new \RuntimeException('This inspection has already been submitted or is closed.');
            }

            $this->assertWindowOpen($locked);
            $previous = $this->reinspectionTarget($locked);
            $wasOverdue = $this->submittedLate($locked);

            $period = Database::fetchOne('SELECT slot_id FROM inspection_periods WHERE id = :pid', ['pid' => (int) $locked['period_id']]);
            $slotId = $period ? (int) $period['slot_id'] : 0;

            $submissionNo = $this->inspections->nextInspectionSubmissionNo((int) $locked['period_id'], (int) $locked['lab_id']);
            $now = gmdate('Y-m-d H:i:s.u');
            $failed = 0;
            $yes = 0;
            $no = 0;
            $na = 0;

            foreach ($items as $item) {
                $resp = $answers[(int) $item['id']] ?? null;
                if ($resp === 'yes') {
                    $yes++;
                } elseif ($resp === 'no') {
                    $no++;
                    if ((int) $item['is_mandatory'] === 1) {
                        $failed++;
                    }
                } elseif ($resp === 'na') {
                    $na++;
                }
            }

            $total = count($items);
            $result = $failed > 0 ? 'fail' : 'pass';

            $inspectionId = Database::insert(
                'INSERT INTO inspections (reference_number, requirement_id, period_id, schedule_id, slot_id, block_id, lab_id, template_id, template_version, template_name_snapshot, mode, inspector_id, assigned_exec_id, submission_no, reinspection_of_id, inspection_date, submitted_at, result, failed_count, no_count, na_count, total_count, remarks, status, was_overdue, created_by, created_at, updated_at)
                 VALUES (:ref, :req_id, :period_id, :schedule_id, :slot_id, :block_id, :lab_id, :template_id, :template_version, :template_name_snapshot, \'detailed\', :inspector_id, :assigned_exec_id, :submission_no, :reinspection_of_id, :inspection_date, :submitted_at, :result, :failed_count, :no_count, :na_count, :total_count, :remarks, \'submitted\', :was_overdue, :created_by, NOW(6), NOW(6))',
                [
                    'ref'                    => $ref,
                    'req_id'                 => (int) $locked['id'],
                    'period_id'              => (int) $locked['period_id'],
                    'schedule_id'            => (int) $loaded['schedule_id'],
                    'slot_id'                => $slotId,
                    'block_id'               => (int) $locked['block_id'],
                    'lab_id'                 => (int) $locked['lab_id'],
                    'template_id'            => (int) $template['id'],
                    'template_version'       => (int) $template['version'],
                    'template_name_snapshot' => (string) $template['name'],
                    'inspector_id'           => $userId,
                    'assigned_exec_id'       => $locked['assigned_exec_id'] ? (int) $locked['assigned_exec_id'] : null,
                    'submission_no'          => $submissionNo,
                    'reinspection_of_id'     => $previous !== null ? ((int) ($previous['id'] ?? 0) ?: null) : null,
                    'inspection_date'        => gmdate('Y-m-d'),
                    'submitted_at'           => $now,
                    'result'                 => $result,
                    'failed_count'           => $failed,
                    'no_count'               => $no,
                    'na_count'               => $na,
                    'total_count'            => $total,
                    'remarks'                => $remarks !== '' ? $remarks : null,
                    'was_overdue'            => $wasOverdue,
                    'created_by'             => $userId,
                ]
            );

            foreach ($items as $item) {
                $resp = $answers[(int) $item['id']] ?? 'na';
                $isMandatory = (int) ($item['is_mandatory'] ?? 0) === 1;
                $isFailed = ($resp === 'no' && $isMandatory) ? 1 : 0;
                $requiresDamage = ($resp === 'no' && (int) ($item['requires_damage_on_no'] ?? 0) === 1) ? 1 : 0;
                $groupName = null;
                if (!empty($item['group_id'])) {
                    $g = Database::fetchOne('SELECT name FROM checklist_item_groups WHERE id = :id', ['id' => (int) $item['group_id']]);
                    $groupName = $g['name'] ?? null;
                }

                Database::insert(
                    'INSERT INTO inspection_answers (inspection_id, checklist_item_id, item_code_snapshot, item_prompt_snapshot, group_snapshot, item_sort_order, response, is_failed, damage_required, damage_reported, damage_report_count, answered_by, answered_at, created_at)
                     VALUES (:inspection_id, :checklist_item_id, :item_code_snapshot, :item_prompt_snapshot, :group_snapshot, :item_sort_order, :response, :is_failed, :damage_required, 0, 0, :answered_by, :answered_at, NOW(6))',
                    [
                        'inspection_id'       => $inspectionId,
                        'checklist_item_id'   => (int) $item['id'],
                        'item_code_snapshot'  => (string) $item['code'],
                        'item_prompt_snapshot'=> (string) $item['prompt'],
                        'group_snapshot'      => $groupName,
                        'item_sort_order'     => (int) ($item['sort_order'] ?? 0),
                        'response'            => $resp,
                        'is_failed'           => $isFailed,
                        'damage_required'     => $requiresDamage,
                        'answered_by'         => $userId,
                        'answered_at'         => $now,
                    ]
                );
            }

            $this->supersedePrevious($previous, $inspectionId, $ref);

            Database::execute(
                'UPDATE inspection_requirements SET status = \'submitted\', submitted_inspection_id = :iid, completed_at = :completed_at WHERE id = :id',
                ['iid' => $inspectionId, 'completed_at' => $now, 'id' => (int) $locked['id']]
            );

            return $inspectionId;
        });
    }

    /**
     * @param array<string,mixed> $req
     * @param array{schedule_id:int,template:array<string,mixed>} $loaded
     * @param array<string,mixed> $quick
     */
    private function submitQuick(
        array $req,
        array $loaded,
        int $userId,
        string $remarks,
        ?array $user,
        array $quick
    ): int {
        $this->assertAuthorized($req, $userId, $user, 'submit');

        $config = $this->quickConfig($req);
        $pcFaults = [];
        $multimediaFaults = [];

        $pcOk = $quick['pc_ok'] ?? [];
        $pcPower = $quick['pc_power'] ?? [];
        $pcNotes = $quick['pc_note'] ?? [];
        $multimediaOk = $quick['multimedia_ok'] ?? [];
        $multimediaNotes = $quick['multimedia_note'] ?? [];

        for ($no = $config['pc_start']; $no <= $config['pc_end']; $no++) {
            $ok = !empty($pcOk[$no]) && (string) $pcOk[$no] !== '0';
            $powered = !empty($pcPower[$no]) && (string) $pcPower[$no] !== '0';
            if (!$ok || !$powered) {
                $pcFaults[] = [
                    'no'        => $no,
                    'status'    => 'faulty',
                    'powered_on'=> $powered ? 1 : 0,
                    'note'      => $this->assetNote($pcNotes[$no] ?? ''),
                ];
            }
        }

        for ($no = 1; $no <= $config['multimedia_count']; $no++) {
            $available = !empty($multimediaOk[$no]) && (string) $multimediaOk[$no] !== '0';
            if (!$available) {
                $multimediaFaults[] = [
                    'no'     => $no,
                    'status' => 'faulty',
                    'note'   => $this->assetNote($multimediaNotes[$no] ?? ''),
                ];
            }
        }

        $pcFaulty = count($pcFaults);
        $multimediaFaulty = count($multimediaFaults);
        $failed = $pcFaulty + $multimediaFaulty;
        $result = $failed > 0 ? 'fail' : 'pass';
        $ref = $this->inspections->generateReference();
        $template = $loaded['template'];

        return Database::transaction(function () use (
            $req,
            $loaded,
            $template,
            $userId,
            $remarks,
            $config,
            $pcFaults,
            $multimediaFaults,
            $pcFaulty,
            $multimediaFaulty,
            $failed,
            $result,
            $ref
        ) {
            $locked = Database::fetchOne(
                'SELECT * FROM inspection_requirements WHERE id = :id FOR UPDATE',
                ['id' => (int) $req['id']]
            );
            if ($locked === null) {
                throw new \RuntimeException('Requirement not found.');
            }

            $status = (string) ($locked['status'] ?? '');
            if (!in_array($status, ['pending', 'overdue', 'reinspection_required'], true)) {
                throw new \RuntimeException('This inspection has already been submitted or is closed.');
            }

            $this->assertWindowOpen($locked);
            $previous = $this->reinspectionTarget($locked);
            $wasOverdue = $this->submittedLate($locked);

            $period = Database::fetchOne('SELECT slot_id FROM inspection_periods WHERE id = :pid', ['pid' => (int) $locked['period_id']]);
            $slotId = $period ? (int) $period['slot_id'] : 0;
            $submissionNo = $this->inspections->nextInspectionSubmissionNo((int) $locked['period_id'], (int) $locked['lab_id']);
            $now = gmdate('Y-m-d H:i:s.u');

            $inspectionId = Database::insert(
                'INSERT INTO inspections (reference_number, requirement_id, period_id, schedule_id, slot_id, block_id, lab_id, template_id, template_version, template_name_snapshot, mode, inspector_id, assigned_exec_id, submission_no, reinspection_of_id, inspection_date, submitted_at, result, failed_count, no_count, na_count, total_count, quick_pc_total, quick_pc_ok, quick_pc_faulty, quick_multimedia_total, quick_multimedia_ok, quick_multimedia_faulty, remarks, status, was_overdue, created_by, created_at, updated_at)
                 VALUES (:ref, :req_id, :period_id, :schedule_id, :slot_id, :block_id, :lab_id, :template_id, :template_version, :template_name_snapshot, \'quick\', :inspector_id, :assigned_exec_id, :submission_no, :reinspection_of_id, :inspection_date, :submitted_at, :result, :failed_count, :failed_count_no, 0, :total_count, :pc_total, :pc_ok, :pc_faulty, :mm_total, :mm_ok, :mm_faulty, :remarks, \'submitted\', :was_overdue, :created_by, NOW(6), NOW(6))',
                [
                    'ref'                    => $ref,
                    'req_id'                 => (int) $locked['id'],
                    'period_id'              => (int) $locked['period_id'],
                    'schedule_id'            => (int) $loaded['schedule_id'],
                    'slot_id'                => $slotId,
                    'block_id'               => (int) $locked['block_id'],
                    'lab_id'                 => (int) $locked['lab_id'],
                    'template_id'            => (int) $template['id'],
                    'template_version'       => (int) $template['version'],
                    'template_name_snapshot' => (string) $template['name'],
                    'inspector_id'           => $userId,
                    'assigned_exec_id'       => $locked['assigned_exec_id'] ? (int) $locked['assigned_exec_id'] : null,
                    'submission_no'          => $submissionNo,
                    'reinspection_of_id'     => $previous !== null ? ((int) ($previous['id'] ?? 0) ?: null) : null,
                    'inspection_date'        => gmdate('Y-m-d'),
                    'submitted_at'           => $now,
                    'result'                 => $result,
                    'failed_count'           => $failed,
                    'failed_count_no'        => $failed,
                    'total_count'            => $config['pc_count'] + $config['multimedia_count'],
                    'pc_total'               => $config['pc_count'],
                    'pc_ok'                  => $config['pc_count'] - $pcFaulty,
                    'pc_faulty'              => $pcFaulty,
                    'mm_total'               => $config['multimedia_count'],
                    'mm_ok'                  => $config['multimedia_count'] - $multimediaFaulty,
                    'mm_faulty'              => $multimediaFaulty,
                    'remarks'                => $remarks !== '' ? $remarks : null,
                    'was_overdue'            => $wasOverdue,
                    'created_by'             => $userId,
                ]
            );

            foreach ($pcFaults as $fault) {
                Database::insert(
                    'INSERT INTO quick_inspection_assets (inspection_id, asset_type, asset_no, status, powered_on, note, created_at)
                     VALUES (:inspection_id, \'pc\', :asset_no, :status, :powered_on, :note, NOW(6))',
                    [
                        'inspection_id' => $inspectionId,
                        'asset_no'      => (int) $fault['no'],
                        'status'        => 'faulty',
                        'powered_on'    => (int) $fault['powered_on'],
                        'note'          => $fault['note'],
                    ]
                );
            }

            foreach ($multimediaFaults as $fault) {
                Database::insert(
                    'INSERT INTO quick_inspection_assets (inspection_id, asset_type, asset_no, status, powered_on, note, created_at)
                     VALUES (:inspection_id, \'multimedia\', :asset_no, :status, NULL, :note, NOW(6))',
                    [
                        'inspection_id' => $inspectionId,
                        'asset_no'      => (int) $fault['no'],
                        'status'        => 'faulty',
                        'note'          => $fault['note'],
                    ]
                );
            }

            $this->supersedePrevious($previous, $inspectionId, $ref);

            Database::execute(
                'UPDATE inspection_requirements SET status = \'submitted\', submitted_inspection_id = :iid, completed_at = :completed_at WHERE id = :id',
                ['iid' => $inspectionId, 'completed_at' => $now, 'id' => (int) $locked['id']]
            );

            return $inspectionId;
        });
    }

    private function assetNote(mixed $note): ?string
    {
        if (!is_string($note) && !is_numeric($note)) {
            return null;
        }

        $note = trim((string) $note);

        return $note !== '' ? mb_substr($note, 0, 255) : null;
    }
}
