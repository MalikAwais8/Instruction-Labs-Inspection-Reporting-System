<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Execution: inspection requirements, submitted inspections and answers.
 *
 * Note the circular foreign key: inspection_requirements.submitted_inspection_id
 * points at inspections.id while inspections.requirement_id points back. The
 * requirement-side constraint is therefore added by a deferred ALTER TABLE
 * after the inspections table exists.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE inspection_requirements (
                id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                period_id                BIGINT UNSIGNED NOT NULL,
                lab_id                   BIGINT UNSIGNED NOT NULL,
                block_id                 BIGINT UNSIGNED NOT NULL,
                assigned_exec_id         BIGINT UNSIGNED NULL,
                status                   ENUM(\'pending\',\'submitted\',\'overdue\',\'missed\',\'reinspection_required\') NOT NULL DEFAULT \'pending\',
                due_at                   DATETIME(6) NOT NULL,
                submitted_inspection_id  BIGINT UNSIGNED NULL,
                completed_at             DATETIME(6) NULL,
                reinspection_requested_by BIGINT UNSIGNED NULL,
                reinspection_requested_at DATETIME(6) NULL,
                reinspection_reason      VARCHAR(255) NULL,
                created_at               DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at               DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_requirements_period_lab (period_id, lab_id),
                KEY idx_requirements_status (status, due_at),
                KEY idx_requirements_exec (assigned_exec_id, status),
                KEY idx_requirements_lab (lab_id, status),
                CONSTRAINT fk_requirements_period FOREIGN KEY (period_id) REFERENCES inspection_periods (id) ON DELETE CASCADE,
                CONSTRAINT fk_requirements_lab FOREIGN KEY (lab_id) REFERENCES labs (id) ON DELETE RESTRICT,
                CONSTRAINT fk_requirements_block FOREIGN KEY (block_id) REFERENCES blocks (id) ON DELETE RESTRICT,
                CONSTRAINT fk_requirements_exec FOREIGN KEY (assigned_exec_id) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_requirements_reinspect_by FOREIGN KEY (reinspection_requested_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE inspections (
                id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                reference_number       VARCHAR(30)   NOT NULL,
                requirement_id         BIGINT UNSIGNED NULL,
                period_id              BIGINT UNSIGNED NOT NULL,
                schedule_id            BIGINT UNSIGNED NOT NULL,
                slot_id                BIGINT UNSIGNED NOT NULL,
                block_id               BIGINT UNSIGNED NOT NULL,
                lab_id                 BIGINT UNSIGNED NOT NULL,
                template_id            BIGINT UNSIGNED NOT NULL,
                template_version       INT            NOT NULL,
                template_name_snapshot VARCHAR(150)   NOT NULL,
                inspector_id           BIGINT UNSIGNED NOT NULL,
                assigned_exec_id       BIGINT UNSIGNED NULL,
                submission_no          INT            NOT NULL DEFAULT 1,
                reinspection_of_id     BIGINT UNSIGNED NULL,
                corrects_inspection_id BIGINT UNSIGNED NULL,
                inspection_date        DATE           NOT NULL,
                submitted_at           DATETIME(6)    NOT NULL,
                result                 ENUM(\'pass\',\'fail\',\'partial\') NOT NULL DEFAULT \'pass\',
                failed_count           INT            NOT NULL DEFAULT 0,
                no_count               INT            NOT NULL DEFAULT 0,
                na_count               INT            NOT NULL DEFAULT 0,
                total_count            INT            NOT NULL DEFAULT 0,
                remarks                TEXT           NULL,
                status                 ENUM(\'submitted\',\'superseded\',\'void\') NOT NULL DEFAULT \'submitted\',
                void_reason            VARCHAR(255)   NULL,
                voided_by              BIGINT UNSIGNED NULL,
                voided_at              DATETIME(6)    NULL,
                created_by             BIGINT UNSIGNED NULL,
                created_at             DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at             DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_inspections_reference (reference_number),
                UNIQUE KEY uq_inspections_submission (period_id, lab_id, submission_no),
                KEY idx_inspections_lab_period (lab_id, period_id),
                KEY idx_inspections_submitted_at (submitted_at),
                KEY idx_inspections_inspector (inspector_id, submitted_at),
                KEY idx_inspections_result (result, submitted_at),
                KEY idx_inspections_status (status),
                KEY idx_inspections_block (block_id, inspection_date),
                KEY idx_inspections_assignment (assigned_exec_id, inspection_date),
                CONSTRAINT fk_inspections_requirement FOREIGN KEY (requirement_id) REFERENCES inspection_requirements (id) ON DELETE SET NULL,
                CONSTRAINT fk_inspections_period FOREIGN KEY (period_id) REFERENCES inspection_periods (id) ON DELETE RESTRICT,
                CONSTRAINT fk_inspections_schedule FOREIGN KEY (schedule_id) REFERENCES inspection_schedules (id) ON DELETE RESTRICT,
                CONSTRAINT fk_inspections_slot FOREIGN KEY (slot_id) REFERENCES schedule_slots (id) ON DELETE RESTRICT,
                CONSTRAINT fk_inspections_block FOREIGN KEY (block_id) REFERENCES blocks (id) ON DELETE RESTRICT,
                CONSTRAINT fk_inspections_lab FOREIGN KEY (lab_id) REFERENCES labs (id) ON DELETE RESTRICT,
                CONSTRAINT fk_inspections_template FOREIGN KEY (template_id) REFERENCES checklist_templates (id) ON DELETE RESTRICT,
                CONSTRAINT fk_inspections_inspector FOREIGN KEY (inspector_id) REFERENCES users (id) ON DELETE RESTRICT,
                CONSTRAINT fk_inspections_assigned FOREIGN KEY (assigned_exec_id) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_inspections_reinspection FOREIGN KEY (reinspection_of_id) REFERENCES inspections (id) ON DELETE SET NULL,
                CONSTRAINT fk_inspections_correction FOREIGN KEY (corrects_inspection_id) REFERENCES inspections (id) ON DELETE SET NULL,
                CONSTRAINT fk_inspections_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_inspections_voided_by FOREIGN KEY (voided_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            // Deferred constraint (circular FK) — inspections now exists.
            'ALTER TABLE inspection_requirements
                ADD CONSTRAINT fk_requirements_submitted FOREIGN KEY (submitted_inspection_id) REFERENCES inspections (id) ON DELETE SET NULL',

            'CREATE TABLE inspection_answers (
                id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                inspection_id       BIGINT UNSIGNED NOT NULL,
                checklist_item_id   BIGINT UNSIGNED NOT NULL,
                item_code_snapshot  VARCHAR(40)  NOT NULL,
                item_prompt_snapshot TEXT        NOT NULL,
                group_snapshot      VARCHAR(120) NULL,
                item_sort_order     INT          NOT NULL DEFAULT 0,
                response            ENUM(\'yes\',\'no\',\'na\') NOT NULL,
                is_failed           TINYINT(1)   NOT NULL DEFAULT 0,
                damage_required     TINYINT(1)   NOT NULL DEFAULT 0,
                damage_reported     TINYINT(1)   NOT NULL DEFAULT 0,
                damage_report_count INT          NOT NULL DEFAULT 0,
                answered_by         BIGINT UNSIGNED NOT NULL,
                answered_at         DATETIME(6)  NOT NULL,
                created_at          DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_answers_inspection_item (inspection_id, checklist_item_id),
                KEY idx_answers_item_failed (checklist_item_id, is_failed),
                KEY idx_answers_inspection_failed (inspection_id, is_failed),
                CONSTRAINT fk_answers_inspection FOREIGN KEY (inspection_id) REFERENCES inspections (id) ON DELETE CASCADE,
                CONSTRAINT fk_answers_item FOREIGN KEY (checklist_item_id) REFERENCES checklist_items (id) ON DELETE RESTRICT,
                CONSTRAINT fk_answers_user FOREIGN KEY (answered_by) REFERENCES users (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statement('ALTER TABLE inspection_requirements DROP FOREIGN KEY fk_requirements_submitted');

        $this->statements([
            'DROP TABLE IF EXISTS inspection_answers',
            'DROP TABLE IF EXISTS inspections',
            'DROP TABLE IF EXISTS inspection_requirements',
        ]);
    }
};
