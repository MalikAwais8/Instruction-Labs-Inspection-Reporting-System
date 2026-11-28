<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Add the configurable quick inspection mode.
 *
 * Existing labs default to the detailed checklist workflow. Quick-mode labs
 * carry their own PC/multimedia grid configuration, and submitted quick
 * inspections keep per-asset findings in quick_inspection_assets.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            "ALTER TABLE labs
                ADD COLUMN inspection_mode ENUM('detailed','quick') NOT NULL DEFAULT 'detailed' AFTER requires_inspection,
                ADD COLUMN quick_pc_count INT NOT NULL DEFAULT 40 AFTER inspection_mode,
                ADD COLUMN quick_pc_columns INT NOT NULL DEFAULT 4 AFTER quick_pc_count,
                ADD COLUMN quick_multimedia_count INT NOT NULL DEFAULT 1 AFTER quick_pc_columns",

            "ALTER TABLE inspections
                ADD COLUMN mode ENUM('detailed','quick') NOT NULL DEFAULT 'detailed' AFTER template_name_snapshot,
                ADD COLUMN quick_pc_total INT NOT NULL DEFAULT 0 AFTER total_count,
                ADD COLUMN quick_pc_ok INT NOT NULL DEFAULT 0 AFTER quick_pc_total,
                ADD COLUMN quick_pc_faulty INT NOT NULL DEFAULT 0 AFTER quick_pc_ok,
                ADD COLUMN quick_multimedia_total INT NOT NULL DEFAULT 0 AFTER quick_pc_faulty,
                ADD COLUMN quick_multimedia_ok INT NOT NULL DEFAULT 0 AFTER quick_multimedia_total,
                ADD COLUMN quick_multimedia_faulty INT NOT NULL DEFAULT 0 AFTER quick_multimedia_ok",

            'CREATE TABLE quick_inspection_assets (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                inspection_id   BIGINT UNSIGNED NOT NULL,
                asset_type      ENUM(\'pc\',\'multimedia\') NOT NULL,
                asset_no        INT            NOT NULL,
                status          ENUM(\'ok\',\'faulty\') NOT NULL DEFAULT \'ok\',
                powered_on      TINYINT(1)     NULL,
                note            VARCHAR(255)   NULL,
                created_at      DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_quick_assets_inspection_asset (inspection_id, asset_type, asset_no),
                KEY idx_quick_assets_status (asset_type, status),
                CONSTRAINT fk_quick_assets_inspection FOREIGN KEY (inspection_id) REFERENCES inspections (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statement('DROP TABLE IF EXISTS quick_inspection_assets');

        $this->statements([
            'ALTER TABLE inspections DROP COLUMN quick_multimedia_faulty',
            'ALTER TABLE inspections DROP COLUMN quick_multimedia_ok',
            'ALTER TABLE inspections DROP COLUMN quick_multimedia_total',
            'ALTER TABLE inspections DROP COLUMN quick_pc_faulty',
            'ALTER TABLE inspections DROP COLUMN quick_pc_ok',
            'ALTER TABLE inspections DROP COLUMN quick_pc_total',
            'ALTER TABLE inspections DROP COLUMN mode',
            'ALTER TABLE labs DROP COLUMN quick_multimedia_count',
            'ALTER TABLE labs DROP COLUMN quick_pc_columns',
            'ALTER TABLE labs DROP COLUMN quick_pc_count',
            'ALTER TABLE labs DROP COLUMN inspection_mode',
        ]);
    }
};
