<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;
use App\Models\AssignmentRepository;
use App\Models\UserRepository;
use App\Services\AssignmentService;
use App\Services\AuditService;
use App\Support\Database;

/**
 * One-off repair for assignment snapshots written before propagation existed.
 *
 * Without options it recalculates every open target from the active rules.
 * With --assignment=ID --user=ID it also applies an assignment edit that was
 * silently ignored by the old update screen, then propagates that edit.
 */
final class AssignmentRepairCommand extends Command
{
    public function name(): string
    {
        return 'assignments:repair';
    }

    public function description(): string
    {
        return 'Recalculate open assignment snapshots (requires --confirm)';
    }

    public function handle(array $options, Console $console): int
    {
        if (!$this->flag($options, 'confirm')) {
            $console->error('Refusing to change records without --confirm. Take a database backup first.');

            return 1;
        }

        $actorOption = $this->option($options, 'actor');
        $actorId = $actorOption !== null && $actorOption !== '' ? (int) $actorOption : null;
        $assignmentOption = $this->option($options, 'assignment');
        $userOption = $this->option($options, 'user');

        if (($assignmentOption === null) !== ($userOption === null)) {
            $console->error('--assignment and --user must be supplied together.');

            return 1;
        }

        $service = new AssignmentService();

        if ($assignmentOption !== null && $userOption !== null) {
            return $this->repairOne((int) $assignmentOption, (int) $userOption, $actorId, $service, $console);
        }

        $result = $service->repairAll($actorId);

        $console->success(
            'Recalculated ' . $result['schedule_labs'] . ' schedule target(s) and '
            . $result['requirements'] . ' open requirement(s) across ' . $result['labs'] . ' lab(s).'
        );
        $console->info('Submitted inspections, their answers and missed requirements were not changed.');

        return 0;
    }

    private function repairOne(
        int $assignmentId,
        int $userId,
        ?int $actorId,
        AssignmentService $service,
        Console $console
    ): int {
        $assignments = new AssignmentRepository();
        $users = new UserRepository();
        $before = $assignments->find($assignmentId);

        if ($before === null) {
            $console->error('Assignment #' . $assignmentId . ' does not exist.');

            return 1;
        }
        if ($userId <= 0 || $users->find($userId) === null) {
            $console->error('User #' . $userId . ' does not exist.');

            return 1;
        }

        $after = $before;
        $after['user_id'] = $userId;

        $result = Database::transaction(static function () use (
            $assignments,
            $service,
            $assignmentId,
            $userId,
            $before,
            $after,
            $actorId
        ): array {
            $assignments->update($assignmentId, ['user_id' => $userId]);
            $propagation = $service->afterChange($before, $after, $actorId);

            AuditService::log('assignments.repaired', 'assignment', (string) $assignmentId, 'Repaired assignment executive.', [
                'previous_user_id' => (int) $before['user_id'],
                'user_id'          => $userId,
                'propagation'      => $propagation,
            ]);

            return $propagation;
        });

        $console->success(
            'Assignment #' . $assignmentId . ' now belongs to user #' . $userId . '. '
            . 'Recalculated ' . $result['schedule_labs'] . ' schedule target(s) and '
            . $result['requirements'] . ' open requirement(s).'
        );
        $console->info('Submitted inspections, their answers and missed requirements were not changed.');

        return 0;
    }
}
