<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Maintenance: damage reports, status history and comments.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE damage_reports (
                id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                reference_number      VARCHAR(30)   NOT NULL,
                inspection_id         BIGINT UNSIGNED NULL,
                inspection_answer_id  BIGINT UNSIGNED NULL,
                block_id              BIGINT UNSIGNED NOT NULL,
                lab_id                BIGINT UNSIGNED NOT NULL,
                checklist_item_id     BIGINT UNSIGNED NULL,
                item_prompt_snapshot  TEXT           NULL,
                title                 VARCHAR(180)   NOT NULL,
                description           TEXT           NOT NULL,
                severity              ENUM(\'low\',\'medium\',\'high\',\'critical\') NOT NULL DEFAULT \'medium\',
                status                ENUM(\'reported\',\'under_review\',\'in_progress\',\'resolved\',\'closed\') NOT NULL DEFAULT \'reported\',
                reported_by           BIGINT UNSIGNED NOT NULL,
                reported_at           DATETIME(6)    NOT NULL,
                assigned_to           BIGINT UNSIGNED NULL,
                assigned_by           BIGINT UNSIGNED NULL,
                assigned_at           DATETIME(6)    NULL,
                target_resolve_at     DATETIME(6)    NULL,
                resolution_notes      TEXT           NULL,
                resolved_by           BIGINT UNSIGNED NULL,
                resolved_at           DATETIME(6)    NULL,
                closed_by             BIGINT UNSIGNED NULL,
                closed_at             DATETIME(6)    NULL,
                is_archived           TINYINT(1)     NOT NULL DEFAULT 0,
                created_at            DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at            DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_damage_reference (reference_number),
                KEY idx_damage_status (status, severity),
                KEY idx_damage_lab (lab_id, status),
                KEY idx_damage_inspection (inspection_id),
                KEY idx_damage_reported_at (reported_at),
                KEY idx_damage_assigned (assigned_to, status),
                CONSTRAINT fk_damage_inspection FOREIGN KEY (inspection_id) REFERENCES inspections (id) ON DELETE RESTRICT,
                CONSTRAINT fk_damage_answer FOREIGN KEY (inspection_answer_id) REFERENCES inspection_answers (id) ON DELETE SET NULL,
                CONSTRAINT fk_damage_block FOREIGN KEY (block_id) REFERENCES blocks (id) ON DELETE RESTRICT,
                CONSTRAINT fk_damage_lab FOREIGN KEY (lab_id) REFERENCES labs (id) ON DELETE RESTRICT,
                CONSTRAINT fk_damage_item FOREIGN KEY (checklist_item_id) REFERENCES checklist_items (id) ON DELETE SET NULL,
                CONSTRAINT fk_damage_reporter FOREIGN KEY (reported_by) REFERENCES users (id) ON DELETE RESTRICT,
                CONSTRAINT fk_damage_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_damage_assigner FOREIGN KEY (assigned_by) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_damage_resolver FOREIGN KEY (resolved_by) REFERENCES users (id) ON DELETE SET NULL,
                CONSTRAINT fk_damage_closer FOREIGN KEY (closed_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE damage_status_history (
                id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                damage_report_id BIGINT UNSIGNED NOT NULL,
                from_status      ENUM(\'reported\',\'under_review\',\'in_progress\',\'resolved\',\'closed\') NULL,
                to_status        ENUM(\'reported\',\'under_review\',\'in_progress\',\'resolved\',\'closed\') NOT NULL,
                note             VARCHAR(500) NULL,
                changed_by       BIGINT UNSIGNED NOT NULL,
                changed_at       DATETIME(6)  NOT NULL,
                created_at       DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_damage_history (damage_report_id, changed_at),
                CONSTRAINT fk_damage_history_damage FOREIGN KEY (damage_report_id) REFERENCES damage_reports (id) ON DELETE CASCADE,
                CONSTRAINT fk_damage_history_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE damage_comments (
                id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                damage_report_id BIGINT UNSIGNED NOT NULL,
                author_id        BIGINT UNSIGNED NOT NULL,
                body             TEXT NOT NULL,
                created_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_damage_comments_damage (damage_report_id, created_at),
                CONSTRAINT fk_damage_comments_damage FOREIGN KEY (damage_report_id) REFERENCES damage_reports (id) ON DELETE CASCADE,
                CONSTRAINT fk_damage_comments_user FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS damage_comments',
            'DROP TABLE IF EXISTS damage_status_history',
            'DROP TABLE IF EXISTS damage_reports',
        ]);
    }
};
