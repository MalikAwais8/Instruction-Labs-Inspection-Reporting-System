<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Apply the university operating hours (07:30-21:00) to every existing slot
 * and to the periods/requirements generated from those slots.
 *
 * Period timestamps are stored in UTC, so they are rebuilt from each
 * schedule's own timezone. The catch-up deadline (closes_at) is unaffected.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->applyHours('07:30', '21:00');
    }

    public function down(): void
    {
        $this->applyHours('09:00', '17:00');
    }

    private function applyHours(string $opens, string $due): void
    {
        Database::execute(
            'UPDATE schedule_slots SET opens_at = :opens, due_at = :due, updated_at = NOW(6)',
            ['opens' => $opens . ':00', 'due' => $due . ':00']
        );

        [$opensHour, $opensMinute] = array_map('intval', explode(':', $opens));
        [$dueHour, $dueMinute] = array_map('intval', explode(':', $due));
        $utc = new \DateTimeZone('UTC');

        $periods = Database::fetchAll(
            'SELECT p.id, p.opens_at, s.timezone
               FROM inspection_periods p
               JOIN inspection_schedules s ON s.id = p.schedule_id'
        );

        foreach ($periods as $period) {
            try {
                $scheduleTimezone = new \DateTimeZone((string) ($period['timezone'] ?? '') ?: 'Asia/Karachi');
                $localDate = (new \DateTimeImmutable((string) $period['opens_at'], $utc))->setTimezone($scheduleTimezone);
                $newOpens = $localDate->setTime($opensHour, $opensMinute, 0)->setTimezone($utc)->format('Y-m-d H:i:s');
                $newDue = $localDate->setTime($dueHour, $dueMinute, 0)->setTimezone($utc)->format('Y-m-d H:i:s');
            } catch (\Throwable $e) {
                continue;
            }

            Database::execute(
                'UPDATE inspection_periods SET opens_at = :opens, due_at = :due, updated_at = NOW(6) WHERE id = :id',
                ['opens' => $newOpens, 'due' => $newDue, 'id' => (int) $period['id']]
            );
            Database::execute(
                'UPDATE inspection_requirements SET due_at = :due, updated_at = NOW(6) WHERE period_id = :id',
                ['due' => $newDue, 'id' => (int) $period['id']]
            );
        }
    }
};
