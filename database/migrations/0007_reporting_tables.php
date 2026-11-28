<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Reporting: generated reports and share links with recipients.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE report_generations (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                report_type    VARCHAR(60) NOT NULL,
                format         ENUM(\'pdf\',\'csv\',\'xlsx\',\'json\') NOT NULL DEFAULT \'pdf\',
                filters        JSON        NULL,
                filters_hash   CHAR(64)    NULL,
                title          VARCHAR(180) NOT NULL,
                row_count      INT         NOT NULL DEFAULT 0,
                summary        JSON        NULL,
                generated_by   BIGINT UNSIGNED NOT NULL,
                generated_at   DATETIME(6) NOT NULL,
                file_path      VARCHAR(255) NULL,
                file_checksum  CHAR(64)    NULL,
                duration_ms    INT         NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY idx_report_generations_type (report_type, generated_at),
                KEY idx_report_generations_user (generated_by, generated_at),
                CONSTRAINT fk_report_generations_user FOREIGN KEY (generated_by) REFERENCES users (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE report_shares (
                id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                reference_code       VARCHAR(30)   NOT NULL,
                report_generation_id BIGINT UNSIGNED NULL,
                report_type          VARCHAR(60)   NOT NULL,
                title                VARCHAR(180)  NOT NULL,
                description          VARCHAR(500)  NULL,
                filters              JSON          NULL,
                access_mode          ENUM(\'authenticated\',\'token\') NOT NULL DEFAULT \'authenticated\',
                expires_at           DATETIME(6)   NULL,
                revoked_at           DATETIME(6)   NULL,
                revoked_by           BIGINT UNSIGNED NULL,
                revoke_reason        VARCHAR(255)  NULL,
                created_by           BIGINT UNSIGNED NOT NULL,
                created_at           DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                view_count           INT           NOT NULL DEFAULT 0,
                last_viewed_at       DATETIME(6)   NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_report_shares_code (reference_code),
                KEY idx_report_shares_created (created_at),
                KEY idx_report_shares_creator (created_by),
                CONSTRAINT fk_report_shares_generation FOREIGN KEY (report_generation_id) REFERENCES report_generations (id) ON DELETE SET NULL,
                CONSTRAINT fk_report_shares_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
                CONSTRAINT fk_report_shares_revoker FOREIGN KEY (revoked_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE report_share_recipients (
                id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                report_share_id   BIGINT UNSIGNED NOT NULL,
                user_id           BIGINT UNSIGNED NULL,
                email             VARCHAR(190)  NULL,
                recipient_name    VARCHAR(150)  NULL,
                can_download      TINYINT(1)    NOT NULL DEFAULT 1,
                access_token_hash CHAR(64)      NULL,
                token_expires_at  DATETIME(6)   NULL,
                token_revoked_at  DATETIME(6)   NULL,
                first_viewed_at   DATETIME(6)   NULL,
                created_at        DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_share_recipients_share (report_share_id),
                KEY idx_share_recipients_user (user_id),
                KEY idx_share_recipients_email (email),
                CONSTRAINT fk_share_recipients_share FOREIGN KEY (report_share_id) REFERENCES report_shares (id) ON DELETE CASCADE,
                CONSTRAINT fk_share_recipients_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS report_share_recipients',
            'DROP TABLE IF EXISTS report_shares',
            'DROP TABLE IF EXISTS report_generations',
        ]);
    }
};
