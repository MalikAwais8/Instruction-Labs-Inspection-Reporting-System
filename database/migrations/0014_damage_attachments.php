<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Private image attachments for damage reports.
 *
 * Only generated storage names are kept in this table; original file names
 * are for display and never used to build a file path.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE damage_attachments (
                id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                damage_report_id  BIGINT UNSIGNED NOT NULL,
                stored_name       VARCHAR(120)  NOT NULL,
                original_name     VARCHAR(255)  NOT NULL,
                mime_type         VARCHAR(30)   NOT NULL,
                byte_size         INT UNSIGNED  NOT NULL,
                uploaded_by       BIGINT UNSIGNED NOT NULL,
                created_at        DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_damage_attachment_stored_name (stored_name),
                KEY idx_damage_attachments_report (damage_report_id, created_at),
                CONSTRAINT fk_damage_attachment_report FOREIGN KEY (damage_report_id) REFERENCES damage_reports (id) ON DELETE CASCADE,
                CONSTRAINT fk_damage_attachment_uploader FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS damage_attachments',
        ]);
    }
};
