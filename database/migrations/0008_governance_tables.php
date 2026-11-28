<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Governance: audit trail, system settings, reference sequences and notifications.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE audit_logs (
                id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                actor_id     BIGINT UNSIGNED NULL,
                actor_name   VARCHAR(150) NULL,
                actor_role   VARCHAR(80)  NULL,
                action       VARCHAR(80)  NOT NULL,
                entity_type  VARCHAR(60)  NULL,
                entity_id    VARCHAR(64)  NULL,
                entity_label VARCHAR(190) NULL,
                severity     ENUM(\'info\',\'notice\',\'warning\',\'security\') NOT NULL DEFAULT \'info\',
                summary      VARCHAR(255) NULL,
                changes      JSON         NULL,
                ip_address   VARCHAR(45)  NULL,
                user_agent   VARCHAR(255) NULL,
                request_id   CHAR(36)     NULL,
                created_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_audit_actor (actor_id, created_at),
                KEY idx_audit_action (action, created_at),
                KEY idx_audit_entity (entity_type, entity_id),
                KEY idx_audit_created (created_at),
                KEY idx_audit_severity (severity, created_at),
                CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE system_settings (
                id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                setting_key  VARCHAR(100) NOT NULL,
                setting_value TEXT       NULL,
                value_type   ENUM(\'string\',\'int\',\'bool\',\'json\') NOT NULL DEFAULT \'string\',
                category     VARCHAR(50) NOT NULL DEFAULT \'general\',
                label        VARCHAR(150) NULL,
                description  VARCHAR(255) NULL,
                is_sensitive TINYINT(1)  NOT NULL DEFAULT 0,
                updated_by   BIGINT UNSIGNED NULL,
                created_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_settings_key (setting_key),
                KEY idx_settings_category (category),
                CONSTRAINT fk_settings_actor FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE sequences (
                name       VARCHAR(60) NOT NULL,
                value      BIGINT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE notifications (
                id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id      BIGINT UNSIGNED NOT NULL,
                type         VARCHAR(40)  NOT NULL,
                title        VARCHAR(180) NOT NULL,
                body         TEXT         NULL,
                link         VARCHAR(255) NULL,
                related_type VARCHAR(60)  NULL,
                related_id   VARCHAR(64)  NULL,
                read_at      DATETIME(6)  NULL,
                created_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_notifications_user (user_id, read_at, created_at),
                CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS notifications',
            'DROP TABLE IF EXISTS sequences',
            'DROP TABLE IF EXISTS system_settings',
            'DROP TABLE IF EXISTS audit_logs',
        ]);
    }
};
