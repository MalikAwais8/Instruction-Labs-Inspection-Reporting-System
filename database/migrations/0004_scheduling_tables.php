<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Scheduling: schedules, weekly slots, target laboratories and dated periods.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE inspection_schedules (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                name        VARCHAR(150) NOT NULL,
                description VARCHAR(255) NULL,
                template_id BIGINT UNSIGNED NOT NULL,
                timezone    VARCHAR(64)  NOT NULL DEFAULT \'Asia/Karachi\',
                cycle_type  ENUM(\'weekly_fixed\',\'weekly_custom\') NOT NULL DEFAULT \'weekly_fixed\',
                active_from DATE         NOT NULL,
                active_to   DATE         NULL,
                is_active   TINYINT(1)   NOT NULL DEFAULT 1,
                notes       VARCHAR(255) NULL,
                created_by  BIGINT UNSIGNED NULL,
                created_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_schedules_active (is_active, active_from, active_to),
                CONSTRAINT fk_schedules_template FOREIGN KEY (template_id) REFERENCES checklist_templates (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE schedule_slots (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                schedule_id BIGINT UNSIGNED NOT NULL,
                slot_no     TINYINT UNSIGNED NOT NULL,
                weekday     TINYINT UNSIGNED NOT NULL,
                label       VARCHAR(80)  NOT NULL,
                opens_at    TIME         NOT NULL,
                due_at      TIME         NOT NULL,
                sort_order  INT          NOT NULL DEFAULT 0,
                is_active   TINYINT(1)   NOT NULL DEFAULT 1,
                created_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_slots_schedule_slot (schedule_id, slot_no, weekday),
                CONSTRAINT fk_slots_schedule FOREIGN KEY (schedule_id) REFERENCES inspection_schedules (id) ON DELETE CASCADE,
                CONSTRAINT chk_slots_weekday CHECK (weekday BETWEEN 1 AND 7)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE schedule_labs (
                id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                schedule_id      BIGINT UNSIGNED NOT NULL,
                lab_id           BIGINT UNSIGNED NOT NULL,
                assigned_exec_id BIGINT UNSIGNED NULL,
                is_active        TINYINT(1) NOT NULL DEFAULT 1,
                created_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_schedule_labs (schedule_id, lab_id),
                KEY idx_schedule_labs_lab (lab_id),
                CONSTRAINT fk_schedule_labs_schedule FOREIGN KEY (schedule_id) REFERENCES inspection_schedules (id) ON DELETE CASCADE,
                CONSTRAINT fk_schedule_labs_lab FOREIGN KEY (lab_id) REFERENCES labs (id) ON DELETE RESTRICT,
                CONSTRAINT fk_schedule_labs_exec FOREIGN KEY (assigned_exec_id) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE inspection_periods (
                id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                schedule_id  BIGINT UNSIGNED NOT NULL,
                slot_id      BIGINT UNSIGNED NOT NULL,
                cycle_key    VARCHAR(20)  NOT NULL,
                period_label VARCHAR(120) NOT NULL,
                opens_at     DATETIME(6)  NOT NULL,
                due_at       DATETIME(6)  NOT NULL,
                closes_at    DATETIME(6)  NOT NULL,
                status       ENUM(\'scheduled\',\'open\',\'closed\') NOT NULL DEFAULT \'scheduled\',
                created_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_periods_slot_open (slot_id, opens_at),
                KEY idx_periods_window (opens_at, due_at),
                KEY idx_periods_status (status, opens_at),
                CONSTRAINT fk_periods_schedule FOREIGN KEY (schedule_id) REFERENCES inspection_schedules (id) ON DELETE RESTRICT,
                CONSTRAINT fk_periods_slot FOREIGN KEY (slot_id) REFERENCES schedule_slots (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS inspection_periods',
            'DROP TABLE IF EXISTS schedule_labs',
            'DROP TABLE IF EXISTS schedule_slots',
            'DROP TABLE IF EXISTS inspection_schedules',
        ]);
    }
};
