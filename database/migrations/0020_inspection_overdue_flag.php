<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Keep the timeliness of a submitted inspection.
 *
 * Requirements stop being "overdue" once they are submitted, but the fact
 * that a result was filed after its slot's due time must remain visible on
 * the inspection itself. Existing rows are backfilled by the display query
 * from their saved due time, so this migration only adds the stored flag for
 * new submissions.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'ALTER TABLE inspections
                 ADD COLUMN was_overdue TINYINT(1) NOT NULL DEFAULT 0 AFTER status',
            'ALTER TABLE inspections
                 ADD KEY idx_inspections_overdue (was_overdue, submitted_at)',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'ALTER TABLE inspections DROP KEY idx_inspections_overdue',
            'ALTER TABLE inspections DROP COLUMN was_overdue',
        ]);
    }
};
