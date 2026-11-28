<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Align catch-up deadlines with university operating hours.
 *
 * Earlier windows ended at 23:59 on the final catch-up day, but the university
 * closes at 21:00. Active generated periods are moved to 21:00 on the same
 * catch-up day (Monday→Wednesday, Tuesday→Thursday, Wednesday/Thursday→Friday).
 * Submitted inspections and historical/archived periods are never removed.
 */
return new class extends Migration {
    public function up(): void
    {
        $utc = new \DateTimeZone('UTC');
        $closeTime = (string) config('app.business_hours.due', '21:00');
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', $closeTime, $matches)) {
            $closeTime = '21:00';
            $matches = ['21', '00'];
        }
        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        $rows = Database::fetchAll(
            'SELECT p.id, p.opens_at, s.timezone
               FROM inspection_periods p
               JOIN inspection_schedules s ON s.id = p.schedule_id
              WHERE p.superseded_at IS NULL'
        );

        foreach ($rows as $row) {
            try {
                $timezone = new \DateTimeZone((string) ($row['timezone'] ?? '') ?: 'Asia/Karachi');
                $local = (new \DateTimeImmutable((string) $row['opens_at'], $utc))->setTimezone($timezone);
            } catch (\Throwable $e) {
                continue;
            }

            $weekday = (int) $local->format('N');
            $closeWeekday = $weekday > 5 ? $weekday : min($weekday + 2, 5);
            $closeUtc = $local
                ->modify('+' . ($closeWeekday - $weekday) . ' days')
                ->setTime($hour, $minute, 0)
                ->setTimezone($utc)
                ->format('Y-m-d H:i:s');

            Database::execute(
                'UPDATE inspection_periods
                    SET closes_at = :closes_at, updated_at = NOW(6)
                  WHERE id = :id AND closes_at <> :closes_at',
                ['closes_at' => $closeUtc, 'id' => (int) $row['id']]
            );
        }

        \App\Services\SchedulingService::refreshRequirementStatuses();
    }

    public function down(): void
    {
        // The previous midnight values are intentionally not restored: 21:00
        // is the university's published operating close.
    }
};
