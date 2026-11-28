<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Checklist templates, item groups and checklist items.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE checklist_templates (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                code        VARCHAR(50)  NOT NULL,
                version     INT          NOT NULL DEFAULT 1,
                name        VARCHAR(150) NOT NULL,
                description VARCHAR(255) NULL,
                status      ENUM(\'draft\',\'active\',\'retired\') NOT NULL DEFAULT \'draft\',
                is_default  TINYINT(1)   NOT NULL DEFAULT 0,
                is_system   TINYINT(1)   NOT NULL DEFAULT 0,
                activated_at DATETIME(6) NULL,
                retired_at   DATETIME(6) NULL,
                created_by  BIGINT UNSIGNED NULL,
                created_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_templates_code_version (code, version),
                KEY idx_templates_status (status, is_default)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE checklist_item_groups (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                template_id BIGINT UNSIGNED NOT NULL,
                name        VARCHAR(120) NOT NULL,
                description VARCHAR(255) NULL,
                sort_order  INT          NOT NULL DEFAULT 0,
                created_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_item_groups_template (template_id, sort_order),
                CONSTRAINT fk_item_groups_template FOREIGN KEY (template_id) REFERENCES checklist_templates (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE checklist_items (
                id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                template_id          BIGINT UNSIGNED NOT NULL,
                group_id             BIGINT UNSIGNED NULL,
                code                 VARCHAR(40)  NOT NULL,
                prompt               TEXT         NOT NULL,
                help_text            TEXT         NULL,
                response_type        ENUM(\'yes_no\',\'yes_no_na\') NOT NULL DEFAULT \'yes_no\',
                is_mandatory         TINYINT(1)   NOT NULL DEFAULT 1,
                requires_damage_on_no TINYINT(1)  NOT NULL DEFAULT 1,
                allows_extra_damage TINYINT(1)   NOT NULL DEFAULT 1,
                sort_order           INT          NOT NULL DEFAULT 0,
                is_active            TINYINT(1)   NOT NULL DEFAULT 1,
                created_by           BIGINT UNSIGNED NULL,
                created_at           DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at           DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_items_template_code (template_id, code),
                KEY idx_items_template (template_id, is_active, sort_order),
                KEY idx_items_group (group_id),
                CONSTRAINT fk_items_template FOREIGN KEY (template_id) REFERENCES checklist_templates (id) ON DELETE CASCADE,
                CONSTRAINT fk_items_group FOREIGN KEY (group_id) REFERENCES checklist_item_groups (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS checklist_items',
            'DROP TABLE IF EXISTS checklist_item_groups',
            'DROP TABLE IF EXISTS checklist_templates',
        ]);
    }
};
