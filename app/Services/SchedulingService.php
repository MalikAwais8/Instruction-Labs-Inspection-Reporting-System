<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Database;

final class SchedulingService
{
    /**
     * @param array<string,mixed>|null $summary Receives created counts, skipped past windows, and reconciliation counts.
     */
    public function generatePeriods(int $scheduleId, string $range = 'current_week', ?array &$summary = null): int
    {
        $summary = [
            'created'      => 0,
            'skipped_past' => [],
            'removed'      => 0,
            'superseded'   => 0,
        ];

        $schedule = Database::fetchOne('SELECT * FROM inspection_schedules WHERE id = :id', ['id' => $scheduleId]);
        if ($schedule === null) {
            throw new \RuntimeException('Schedule not found.');
        }

        $slots = Database::fetchAll('SELECT * FROM schedule_slots WHERE schedule_id = :id AND is_active = 1 ORDER BY slot_no ASC', ['id' => $scheduleId]);
        if (empty($slots)) {
            throw new \RuntimeException('No active slots configured.');
        }

        $scheduleLabs = Database::fetchAll('SELECT * FROM schedule_labs WHERE schedule_id = :id AND is_active = 1', ['id' => $scheduleId]);
        if (empty($scheduleLabs)) {
            return 0;
        }

        $created = 0;
        $tz = new \DateTimeZone($schedule['timezone'] ?? 'Asia/Karachi');
        $now = new \DateTimeImmutable('now', $tz);

        $weekCount = match ($range) {
            'two_weeks'   => 2,
            'three_weeks' => 3,
            'month'       => 4,
            default => 1,
        };

        // A future schedule generates from its own start week, not from today's week.
        $anchor = self::generationAnchor($schedule, $now);
        $weekStart = self::weekStartDay($schedule);
        $utc = new \DateTimeZone('UTC');
        $weekdayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

        // Kept windows are the ones the current slot configuration produces.
        // Any other generated period inside the same active week is obsolete
        // and must not keep appearing in the register after a weekday change.
        $intendedOpens = [];
        $reconcileRanges = [];

        return Database::transaction(function () use (
            $scheduleId,
            $schedule,
            $slots,
            $scheduleLabs,
            $now,
            $weekCount,
            $anchor,
            $weekStart,
            $utc,
            $weekdayNames,
            &$summary,
            &$created,
            &$intendedOpens,
            &$reconcileRanges
        ): int {
            for ($weekOffset = 0; $weekOffset < $weekCount; $weekOffset++) {
                $weekAnchor = $anchor->modify('+' . $weekOffset . ' week');

                // The active range applies to the whole generated week, not to each
                // slot's own day. The week starts on active_from's weekday, so a
                // Friday start still owns its Wednesday slot later in that week.
                if (!self::weekInActiveRange($weekAnchor, $schedule)) {
                    continue;
                }

                $windows = [];
                $lastDay = null;

                foreach ($slots as $slot) {
                    $weekday = max(1, min(7, (int) $slot['weekday'])); // 1=Mon .. 7=Sun
                    $dayOffset = ($weekday - $weekStart + 7) % 7;
                    $day = $weekAnchor->modify('+' . $dayOffset . ' days');
                    $dayDate = $day->format('Y-m-d');

                    $opensStr = (string) ($slot['opens_at'] ?? ((string) config('app.business_hours.opens') . ':00'));
                    $dueStr = (string) ($slot['due_at'] ?? ((string) config('app.business_hours.due') . ':00'));
                    $opens = $day->setTime((int) substr($opensStr, 0, 2), (int) substr($opensStr, 3, 2), (int) substr($opensStr, 6, 2));
                    $due = $day->setTime((int) substr($dueStr, 0, 2), (int) substr($dueStr, 3, 2), (int) substr($dueStr, 6, 2));

                    if ($lastDay === null || $day > $lastDay) {
                        $lastDay = $day;
                    }
                    $windows[] = [
                        'slot'    => $slot,
                        'day'     => $day,
                        'dayDate' => $dayDate,
                        'opens'   => $opens,
                        'due'     => $due,
                    ];
                }

                if ($lastDay === null) {
                    continue;
                }

                // A week is skipped only after its final slot's own catch-up
                // window has closed. Each period below gets its individual
                // closing deadline.
                $weekCloses = self::slotCloseForDate($lastDay);
                if ($weekCloses <= $now) {
                    foreach ($windows as $window) {
                        $slotWeekday = (int) ($window['slot']['weekday'] ?? 0);
                        $summary['skipped_past'][] = ($weekdayNames[$slotWeekday] ?? ('Day ' . $slotWeekday)) . ' ' . $window['dayDate'];
                    }
                    continue;
                }

                // Only reconcile weeks generation is still responsible for.
                // Closed weeks stay in the database as historical records.
                $reconcileRanges[] = [
                    $weekAnchor->setTimezone($utc)->format('Y-m-d H:i:s'),
                    $weekAnchor->modify('+1 week')->setTimezone($utc)->format('Y-m-d H:i:s'),
                ];

                foreach ($windows as $window) {
                    $slot = $window['slot'];
                    $day = $window['day'];
                    $dayDate = $window['dayDate'];
                    $opens = $window['opens'];
                    $due = $window['due'];

                    $opensUtc = $opens->setTimezone($utc)->format('Y-m-d H:i:s');
                    $dueUtc = $due->setTimezone($utc)->format('Y-m-d H:i:s');
                    $closesUtc = self::slotCloseForDate($day)->setTimezone($utc)->format('Y-m-d H:i:s');

                    $intendedOpens[(int) $slot['id']][$opensUtc] = true;

                    $cycleKey = $day->format('o-\WW') . '-' . (int) $slot['slot_no'];
                    $periodLabel = $slot['label'] . ' - ' . $dayDate;

                    // Look up by the actual unique key (slot_id, opens_at) before
                    // inserting. INSERT IGNORE plus lastInsertId() could return the
                    // ID of an unrelated row when the period already existed.
                    $existing = Database::fetchOne(
                        'SELECT id FROM inspection_periods WHERE slot_id = :slot_id AND opens_at = :opens_at LIMIT 1',
                        ['slot_id' => (int) $slot['id'], 'opens_at' => $opensUtc]
                    );
                    if ($existing !== null) {
                        $periodId = (int) $existing['id'];
                    } else {
                        $periodId = Database::insert(
                            'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                             VALUES (:schedule_id, :slot_id, :cycle_key, :period_label, :opens_at, :due_at, :closes_at, \'open\', NOW(6), NOW(6))',
                            [
                                'schedule_id'  => $scheduleId,
                                'slot_id'      => (int) $slot['id'],
                                'cycle_key'    => $cycleKey,
                                'period_label' => $periodLabel,
                                'opens_at'     => $opensUtc,
                                'due_at'       => $dueUtc,
                                'closes_at'    => $closesUtc,
                            ]
                        );
                    }

                    foreach ($scheduleLabs as $sl) {
                        $lab = Database::fetchOne('SELECT block_id FROM labs WHERE id = :id', ['id' => (int) $sl['lab_id']]);
                        if (!$lab) {
                            continue;
                        }
                        $created += Database::execute(
                            'INSERT IGNORE INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
                             VALUES (:period_id, :lab_id, :block_id, :assigned_exec_id, \'pending\', :due_at, NOW(6), NOW(6))',
                            [
                                'period_id'        => $periodId,
                                'lab_id'           => (int) $sl['lab_id'],
                                'block_id'         => (int) $lab['block_id'],
                                'assigned_exec_id' => $sl['assigned_exec_id'] ? (int) $sl['assigned_exec_id'] : null,
                                'due_at'           => $dueUtc,
                            ]
                        );
                    }
                }
            }

            self::reconcileStalePeriods($scheduleId, $slots, $reconcileRanges, $intendedOpens, $summary);
            self::refreshRequirementStatuses();
            $summary['created'] = $created;

            return $created;
        });
    }

    /**
     * Remove or archive generated windows that no longer match a slot's weekday.
     *
     * Submitted inspections are never deleted. Their period is marked as
     * superseded so it disappears from active registers while the report and
     * answers remain available as history. Empty stale periods are safe to
     * delete because their generated requirements can be regenerated.
     *
     * @param array<int,array<string,mixed>> $slots
     * @param array<int,array{0:string,1:string}> $ranges [from, to) UTC window bounds
     * @param array<int,array<string,bool>> $intendedOpens
     * @param array<string,mixed> $summary
     */
    private static function reconcileStalePeriods(
        int $scheduleId,
        array $slots,
        array $ranges,
        array $intendedOpens,
        array &$summary
    ): void {
        if ($ranges === []) {
            return;
        }

        $reason = 'Slot weekday or time changed; replaced by regenerated requirements.';

        foreach ($slots as $slot) {
            $slotId = (int) $slot['id'];
            $keep = $intendedOpens[$slotId] ?? [];

            foreach ($ranges as [$from, $to]) {
                $stale = Database::fetchAll(
                    'SELECT id, period_label, opens_at
                       FROM inspection_periods
                      WHERE schedule_id = :schedule_id
                        AND slot_id = :slot_id
                        AND opens_at >= :from
                        AND opens_at < :to
                        AND superseded_at IS NULL
                      ORDER BY opens_at ASC',
                    [
                        'schedule_id' => $scheduleId,
                        'slot_id'     => $slotId,
                        'from'        => $from,
                        'to'          => $to,
                    ]
                );

                foreach ($stale as $period) {
                    // DATETIME(6) values include ".000000"; compare only the
                    // second-precision key used when the window was generated.
                    $opensUtc = substr((string) $period['opens_at'], 0, 19);
                    if (isset($keep[$opensUtc])) {
                        continue;
                    }

                    $periodId = (int) $period['id'];
                    $label = (string) ($period['period_label'] ?? ('#' . $periodId));
                    $hasInspections = (int) Database::fetchValue(
                        'SELECT COUNT(*) FROM inspections WHERE period_id = :id',
                        ['id' => $periodId]
                    ) > 0;

                    if ($hasInspections) {
                        Database::execute(
                            "UPDATE inspection_periods
                                SET superseded_at = NOW(6), superseded_reason = :reason, status = 'closed', updated_at = NOW(6)
                              WHERE id = :id",
                            ['reason' => $reason, 'id' => $periodId]
                        );
                        $summary['superseded']++;
                        $action = 'inspection_periods.superseded';
                        $message = 'Archived obsolete generated period ' . $label . ' while preserving submitted inspections.';
                    } else {
                        Database::execute('DELETE FROM inspection_periods WHERE id = :id', ['id' => $periodId]);
                        $summary['removed']++;
                        $action = 'inspection_periods.reconciled';
                        $message = 'Removed obsolete generated period ' . $label . '.';
                    }

                    AuditService::log($action, 'inspection_period', (string) $periodId, $message, [
                        'schedule_id'         => $scheduleId,
                        'slot_id'             => $slotId,
                        'opens_at'            => $opensUtc,
                        'preserved_history'   => $hasInspections,
                    ]);
                }
            }
        }
    }

    /**
     * First weekday of a schedule's generation week (1=Mon .. 7=Sun).
     *
     * The week starts on the weekday of active_from, so a Friday-to-Friday
     * range generates Friday-to-Thursday weeks. Schedules without a start
     * date keep the university's Monday-first default.
     *
     * @param array<string,mixed> $schedule
     */
    public static function weekStartDay(array $schedule): int
    {
        $activeFrom = (string) ($schedule['active_from'] ?? '');
        if ($activeFrom === '') {
            return 1;
        }

        $tz = new \DateTimeZone((string) ($schedule['timezone'] ?? 'Asia/Karachi'));
        $activeDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $activeFrom, $tz);

        return $activeDate === false ? 1 : (int) $activeDate->format('N');
    }

    /**
     * Beginning of the week containing $date, with $weekStart as day one.
     */
    public static function startOfWeek(\DateTimeImmutable $date, int $weekStart): \DateTimeImmutable
    {
        $weekStart = max(1, min(7, $weekStart));
        $daysBack = ((int) $date->format('N') - $weekStart + 7) % 7;

        return $date->modify('-' . $daysBack . ' days')->setTime(0, 0, 0);
    }

    /**
     * First day of the first week a schedule should generate for.
     *
     * A schedule that starts in the future uses the week of its active_from
     * date. A schedule that already started uses the current week so closed
     * windows are never regenerated. Either way the week starts on the
     * weekday of active_from (Monday by default).
     *
     * @param array<string,mixed> $schedule
     */
    public static function generationAnchor(array $schedule, ?\DateTimeImmutable $now = null): \DateTimeImmutable
    {
        $tz = new \DateTimeZone((string) ($schedule['timezone'] ?? 'Asia/Karachi'));
        $now = ($now ?? new \DateTimeImmutable('now', $tz))->setTimezone($tz);
        $weekStart = self::weekStartDay($schedule);
        $anchor = self::startOfWeek($now, $weekStart);

        $activeFrom = (string) ($schedule['active_from'] ?? '');
        if ($activeFrom !== '') {
            $activeDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $activeFrom, $tz);
            if ($activeDate !== false) {
                $activeAnchor = self::startOfWeek($activeDate, $weekStart);
                if ($activeAnchor > $anchor) {
                    $anchor = $activeAnchor;
                }
            }
        }

        return $anchor;
    }

    /**
     * Whether a generated week overlaps the schedule's active date range.
     *
     * Generation is weekly: every configured slot belongs to the week it
     * falls in. Comparing each slot's own date with active_from would drop
     * slots when a schedule starts mid-week, so the comparison is made once
     * against the whole generated week (which starts on active_from's day).
     *
     * @param array<string,mixed> $schedule
     */
    public static function weekInActiveRange(\DateTimeImmutable $weekAnchor, array $schedule): bool
    {
        $weekStart = $weekAnchor->format('Y-m-d');
        $weekEnd = $weekAnchor->modify('+6 days')->format('Y-m-d');

        $activeFrom = (string) ($schedule['active_from'] ?? '');
        $activeTo = $schedule['active_to'] ?? null;

        if ($activeFrom !== '' && $weekEnd < $activeFrom) {
            return false;
        }
        if (is_string($activeTo) && $activeTo !== '' && $weekStart > $activeTo) {
            return false;
        }

        return true;
    }

    /**
     * Hard catch-up deadline for one slot: two days after its scheduled day,
     * capped at Friday so a Thursday slot gets Friday only. Weekend slots keep
     * their own day because the university operating week ends on Friday.
     * The deadline is the university's published closing time (21:00), not the
     * end of the calendar day.
     *
     * The date's timezone is preserved so callers can convert to UTC once, at
     * insert time. Closing the period here also closes submission and turns
     * any still-pending requirement into missed rather than overdue.
     */
    public static function slotCloseForDate(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $weekday = (int) $date->format('N');
        $closeWeekday = $weekday > 5 ? $weekday : min($weekday + 2, 5);
        $closeTime = (string) config('app.business_hours.due', '21:00');
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', $closeTime, $matches)) {
            $closeTime = '21:00';
            $matches = ['21', '00'];
        }

        return $date
            ->modify('+' . ($closeWeekday - $weekday) . ' days')
            ->setTime((int) $matches[1], (int) $matches[2], 0);
    }

    /**
     * End of the supplied day, kept for callers that need a whole-day boundary.
     */
    public static function weekCloseForDate(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date->setTime(23, 59, 59);
    }

    /**
     * Compute live requirement/period statuses without a scheduler.
     *
     * pending -> overdue after the slot's due_at, then -> missed once that
     * slot's two-day catch-up window (closes_at) has ended. Submission stays
     * open until the window ends; once the period is closed, outstanding work
     * is missed and can no longer be submitted.
     */
    public static function refreshRequirementStatuses(): void
    {
        try {
            $nowUtc = gmdate('Y-m-d H:i:s');

            // The whole week's catch-up window has ended: final failure.
            Database::execute(
                "UPDATE inspection_requirements r
                 JOIN inspection_periods p ON p.id = r.period_id
                 SET r.status = 'missed', r.updated_at = NOW(6)
                 WHERE r.status IN ('pending','overdue')
                   AND p.superseded_at IS NULL
                   AND p.closes_at <= :now",
                ['now' => $nowUtc]
            );

            // Past this slot's due time, but the week still has working days left.
            Database::execute(
                "UPDATE inspection_requirements r
                 JOIN inspection_periods p ON p.id = r.period_id
                 SET r.status = 'overdue', r.updated_at = NOW(6)
                 WHERE r.status = 'pending'
                   AND p.superseded_at IS NULL
                   AND p.due_at <= :now
                   AND p.closes_at > :now2",
                ['now' => $nowUtc, 'now2' => $nowUtc]
            );

            // Periods have their own ENUM (scheduled/open/closed). Overdue and
            // missed belong to requirements and must never be written here.
            Database::execute(
                "UPDATE inspection_periods p
                 SET p.status = CASE WHEN p.closes_at <= :now THEN 'closed' ELSE 'open' END,
                     p.updated_at = NOW(6)
                 WHERE p.superseded_at IS NULL
                   AND p.status <> CASE WHEN p.closes_at <= :now2 THEN 'closed' ELSE 'open' END",
                ['now' => $nowUtc, 'now2' => $nowUtc]
            );
        } catch (\Throwable $e) {
            error_log('Requirement status refresh failed: ' . $e->getMessage());
        }
    }
}
