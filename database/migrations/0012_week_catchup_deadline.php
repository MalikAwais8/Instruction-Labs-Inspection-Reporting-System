<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Catch-up deadline for weekly inspection requirements.
 *
 * closes_at used to be due_at + 2 hours, which made it impossible to finish
 * a slot later in the same working week (especially when the second slot was
 * on Friday). It now means the end of the day of the last active slot in that
 * schedule week, so a Tuesday slot can be completed on Wednesday, Thursday or
 * Friday without spilling into the weekend.
 *
 * This backfill keeps already-generated periods consistent with the new rule.
 */
return new class extends Migration {
    public function up(): void
    {
        $utc = new \DateTimeZone('UTC');
        $rows = Database::fetchAll(
            'SELECT p.id, p.schedule_id, p.opens_at, s.timezone
               FROM inspection_periods p
               JOIN inspection_schedules s ON s.id = p.schedule_id'
        );

        $groups = [];
        foreach ($rows as $row) {
            try {
                $timezone = new \DateTimeZone((string) ($row['timezone'] ?? '') ?: 'Asia/Karachi');
                $local = (new \DateTimeImmutable((string) $row['opens_at'], $utc))->setTimezone($timezone);
            } catch (\Throwable $e) {
                continue;
            }

            $key = (int) $row['schedule_id'] . '|' . $local->format('o-\WW');
            $date = $local->format('Y-m-d');

            if (!isset($groups[$key])) {
                $groups[$key] = ['date' => $date, 'timezone' => $timezone, 'ids' => []];
            } elseif ($date > $groups[$key]['date']) {
                $groups[$key]['date'] = $date;
                $groups[$key]['timezone'] = $timezone;
            }
            $groups[$key]['ids'][] = (int) $row['id'];
        }

        foreach ($groups as $group) {
            $close = \DateTimeImmutable::createFromFormat('!Y-m-d', $group['date'], $group['timezone']);
            if ($close === false) {
                continue;
            }

            $closeUtc = $close->setTime(23, 59, 59)->setTimezone($utc)->format('Y-m-d H:i:s');
            foreach ($group['ids'] as $id) {
                Database::execute(
                    'UPDATE inspection_periods SET closes_at = :closes_at, updated_at = NOW(6) WHERE id = :id',
                    ['closes_at' => $closeUtc, 'id' => $id]
                );
            }
        }
    }

    public function down(): void
    {
        // The original per-slot close times are no longer stored anywhere.
    }
};
