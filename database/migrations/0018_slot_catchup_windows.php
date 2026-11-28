<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Per-slot catch-up windows.
 *
 * closes_at used to be the end of the last active slot's day for every period
 * in a week. It now closes two days after each slot's own day, capped at
 * Friday, so a Monday slot ends on Wednesday and a Thursday slot gets only
 * Friday as its reserve day. The deadline is the university's closing time
 * (21:00), not midnight. This backfill updates active generated periods
 * without removing submitted inspections or historical records.
 */
return new class extends Migration {
    public function up(): void
    {
        $utc = new \DateTimeZone('UTC');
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
                ->setTime(21, 0, 0)
                ->setTimezone($utc)
                ->format('Y-m-d H:i:s');

            Database::execute(
                'UPDATE inspection_periods SET closes_at = :closes_at, updated_at = NOW(6) WHERE id = :id',
                ['closes_at' => $closeUtc, 'id' => (int) $row['id']]
            );
        }

        \App\Services\SchedulingService::refreshRequirementStatuses();
    }

    public function down(): void
    {
        // The previous week-wide closing values are not reconstructible.
    }
};
