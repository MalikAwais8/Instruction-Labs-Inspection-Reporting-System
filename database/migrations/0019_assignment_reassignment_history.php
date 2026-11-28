<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Per-requirement reassignment history.
 *
 * Assignment edits now recalculate the executive on open requirements. Each
 * change is recorded with the previous and new executive, the actor and the
 * assignment event so historical attribution stays auditable even if an
 * account is later removed. Submitted inspections are never rewritten.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statement(
            'CREATE TABLE IF NOT EXISTS inspection_requirement_reassignments (
                id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                requirement_id      BIGINT UNSIGNED NOT NULL,
                period_id           BIGINT UNSIGNED NOT NULL,
                lab_id              BIGINT UNSIGNED NOT NULL,
                assignment_id       BIGINT UNSIGNED NULL,
                event               VARCHAR(40)  NOT NULL,
                previous_exec_id    BIGINT UNSIGNED NULL,
                previous_exec_name  VARCHAR(190) NULL,
                new_exec_id         BIGINT UNSIGNED NULL,
                new_exec_name       VARCHAR(190) NULL,
                actor_id            BIGINT UNSIGNED NULL,
                actor_name          VARCHAR(190) NULL,
                reason              VARCHAR(255) NULL,
                created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_irr_requirement (requirement_id, created_at),
                KEY idx_irr_assignment (assignment_id, created_at),
                KEY idx_irr_lab (lab_id, created_at),
                CONSTRAINT fk_irr_previous_exec FOREIGN KEY (previous_exec_id) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_irr_new_exec FOREIGN KEY (new_exec_id) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_irr_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(): void
    {
        $this->dropTable('inspection_requirement_reassignments');
    }
};
