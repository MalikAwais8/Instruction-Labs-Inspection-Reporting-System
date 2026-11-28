<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Structure: blocks, laboratories and executive assignments.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE blocks (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                code        VARCHAR(30)  NOT NULL,
                name        VARCHAR(120) NOT NULL,
                description VARCHAR(255) NULL,
                address     VARCHAR(255) NULL,
                is_active   TINYINT(1)   NOT NULL DEFAULT 1,
                sort_order  INT          NOT NULL DEFAULT 0,
                created_by  BIGINT UNSIGNED NULL,
                created_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                deleted_at  DATETIME(6)  NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_blocks_code (code),
                KEY idx_blocks_active (is_active, deleted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE labs (
                id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                block_id             BIGINT UNSIGNED NOT NULL,
                code                 VARCHAR(30)  NOT NULL,
                name                 VARCHAR(120) NOT NULL,
                room_no              VARCHAR(50)  NULL,
                floor                VARCHAR(30)  NULL,
                description          VARCHAR(255) NULL,
                is_active            TINYINT(1)   NOT NULL DEFAULT 1,
                requires_inspection  TINYINT(1)   NOT NULL DEFAULT 1,
                sort_order           INT          NOT NULL DEFAULT 0,
                created_by           BIGINT UNSIGNED NULL,
                created_at           DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at           DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                deleted_at           DATETIME(6)  NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_labs_block_code (block_id, code),
                KEY idx_labs_active (is_active, deleted_at),
                CONSTRAINT fk_labs_block FOREIGN KEY (block_id) REFERENCES blocks (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE user_assignments (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id         BIGINT UNSIGNED NOT NULL,
                block_id        BIGINT UNSIGNED NULL,
                lab_id          BIGINT UNSIGNED NULL,
                assignment_type ENUM(\'block\',\'lab\') NOT NULL,
                effective_from  DATE         NOT NULL,
                effective_to    DATE         NULL,
                is_active       TINYINT(1)   NOT NULL DEFAULT 1,
                note            VARCHAR(255) NULL,
                assigned_by     BIGINT UNSIGNED NULL,
                created_at      DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at      DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_assignments_user (user_id, is_active, effective_from),
                KEY idx_assignments_block (block_id),
                KEY idx_assignments_lab (lab_id),
                CONSTRAINT fk_assignments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
                CONSTRAINT fk_assignments_block FOREIGN KEY (block_id) REFERENCES blocks (id) ON DELETE CASCADE,
                CONSTRAINT fk_assignments_lab FOREIGN KEY (lab_id) REFERENCES labs (id) ON DELETE CASCADE,
                CONSTRAINT chk_assignments_scope CHECK (
                    (assignment_type = \'block\' AND block_id IS NOT NULL AND lab_id IS NULL) OR
                    (assignment_type = \'lab\'   AND lab_id   IS NOT NULL AND block_id IS NULL)
                )
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS user_assignments',
            'DROP TABLE IF EXISTS labs',
            'DROP TABLE IF EXISTS blocks',
        ]);
    }
};
