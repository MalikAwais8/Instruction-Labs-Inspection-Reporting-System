<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Keep history when a generated inspection window becomes obsolete.
 *
 * Regeneration now reconciles stale windows for the same slot and week. If a
 * stale window has no submitted inspections it can be removed safely. When an
 * inspection already exists, the period is archived instead so the report and
 * its answers remain intact, but it no longer appears in active registers.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'ALTER TABLE inspection_periods
                ADD COLUMN superseded_at DATETIME(6) NULL AFTER updated_at,
                ADD COLUMN superseded_reason VARCHAR(255) NULL AFTER superseded_at,
                ADD KEY idx_periods_superseded (superseded_at, opens_at)',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'ALTER TABLE inspection_periods
                DROP KEY idx_periods_superseded,
                DROP COLUMN superseded_reason,
                DROP COLUMN superseded_at',
        ]);
    }
};
