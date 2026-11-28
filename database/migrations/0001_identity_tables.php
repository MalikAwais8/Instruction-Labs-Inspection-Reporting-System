<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Identity: accounts, roles, permission registry, assignments and telemetry.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'CREATE TABLE users (
                id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                uuid                CHAR(36)      NOT NULL,
                full_name           VARCHAR(150)  NOT NULL,
                email               VARCHAR(190)  NOT NULL,
                email_normalized    VARCHAR(190)  NOT NULL,
                employee_code       VARCHAR(50)   NULL,
                phone               VARCHAR(30)   NULL,
                designation         VARCHAR(120)  NULL,
                password_hash       VARCHAR(255)  NOT NULL,
                password_changed_at DATETIME(6)   NULL,
                must_change_password TINYINT(1)   NOT NULL DEFAULT 0,
                status              ENUM(\'pending\',\'active\',\'suspended\',\'deactivated\') NOT NULL DEFAULT \'pending\',
                is_system_owner     TINYINT(1)    NOT NULL DEFAULT 0,
                timezone            VARCHAR(64)   NULL,
                language            VARCHAR(10)   NOT NULL DEFAULT \'en\',
                failed_login_count  INT UNSIGNED NOT NULL DEFAULT 0,
                locked_until        DATETIME(6)   NULL,
                last_login_at       DATETIME(6)   NULL,
                last_login_ip       VARCHAR(45)   NULL,
                last_activity_at    DATETIME(6)   NULL,
                email_verified_at   DATETIME(6)   NULL,
                external_id         VARCHAR(120)  NULL,
                auth_provider       VARCHAR(30)   NOT NULL DEFAULT \'local\',
                note                TEXT          NULL,
                created_by          BIGINT UNSIGNED NULL,
                created_at          DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at          DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                deleted_at          DATETIME(6)   NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_users_uuid (uuid),
                UNIQUE KEY uq_users_email (email_normalized),
                UNIQUE KEY uq_users_employee_code (employee_code),
                KEY idx_users_status (status, deleted_at),
                KEY idx_users_owner (is_system_owner, status),
                KEY idx_users_name (full_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE roles (
                id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                code             VARCHAR(50)  NOT NULL,
                name             VARCHAR(100) NOT NULL,
                description      VARCHAR(255) NULL,
                is_system        TINYINT(1)   NOT NULL DEFAULT 0,
                hierarchy_level  INT          NOT NULL DEFAULT 0,
                is_assignable    TINYINT(1)   NOT NULL DEFAULT 1,
                created_by       BIGINT UNSIGNED NULL,
                created_at       DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at       DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_roles_code (code),
                KEY idx_roles_level (hierarchy_level)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE permissions (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                code           VARCHAR(80)  NOT NULL,
                name           VARCHAR(120) NOT NULL,
                perm_group     VARCHAR(50)  NOT NULL,
                description    VARCHAR(255) NULL,
                is_system_level TINYINT(1)  NOT NULL DEFAULT 0,
                is_delegable   TINYINT(1)  NOT NULL DEFAULT 1,
                requires_owner TINYINT(1)  NOT NULL DEFAULT 0,
                sort_order     INT          NOT NULL DEFAULT 0,
                created_at     DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at     DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_permissions_code (code),
                KEY idx_permissions_group (perm_group, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE user_roles (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id     BIGINT UNSIGNED NOT NULL,
                role_id     BIGINT UNSIGNED NOT NULL,
                assigned_by BIGINT UNSIGNED NULL,
                assigned_at DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                created_at  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_user_roles (user_id, role_id),
                KEY idx_user_roles_role (role_id),
                CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
                CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE role_permissions (
                id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                role_id       BIGINT UNSIGNED NOT NULL,
                permission_id BIGINT UNSIGNED NOT NULL,
                effect        ENUM(\'allow\',\'deny\') NOT NULL DEFAULT \'allow\',
                granted_by    BIGINT UNSIGNED NULL,
                granted_at    DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                revoked_at    DATETIME(6)  NULL,
                note          VARCHAR(255) NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_role_permissions (role_id, permission_id),
                KEY idx_role_permissions_perm (permission_id),
                CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
                CONSTRAINT fk_role_permissions_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE,
                CONSTRAINT fk_role_permissions_actor FOREIGN KEY (granted_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE user_permissions (
                id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id       BIGINT UNSIGNED NOT NULL,
                permission_id BIGINT UNSIGNED NOT NULL,
                effect        ENUM(\'allow\',\'deny\') NOT NULL DEFAULT \'allow\',
                granted_by    BIGINT UNSIGNED NULL,
                granted_at    DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                expires_at    DATETIME(6)  NULL,
                revoked_at    DATETIME(6)  NULL,
                note          VARCHAR(255) NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_user_permissions (user_id, permission_id),
                KEY idx_user_permissions_perm (permission_id),
                CONSTRAINT fk_user_permissions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
                CONSTRAINT fk_user_permissions_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE,
                CONSTRAINT fk_user_permissions_actor FOREIGN KEY (granted_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE login_attempts (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                identifier     VARCHAR(190) NOT NULL,
                user_id        BIGINT UNSIGNED NULL,
                ip_address     VARCHAR(45)  NULL,
                user_agent     VARCHAR(255) NULL,
                was_successful TINYINT(1)   NOT NULL DEFAULT 0,
                attempted_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                KEY idx_login_attempts_identifier (identifier, attempted_at),
                KEY idx_login_attempts_ip (ip_address, attempted_at),
                KEY idx_login_attempts_user (user_id, attempted_at),
                CONSTRAINT fk_login_attempts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE password_resets (
                id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id       BIGINT UNSIGNED NOT NULL,
                token_hash    CHAR(64)     NOT NULL,
                requested_ip  VARCHAR(45)  NULL,
                expires_at    DATETIME(6)  NOT NULL,
                used_at       DATETIME(6)  NULL,
                created_at    DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                PRIMARY KEY (id),
                UNIQUE KEY uq_password_resets_token (token_hash),
                KEY idx_password_resets_user (user_id, expires_at),
                CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ]);
    }

    public function down(): void
    {
        $this->statements([
            'DROP TABLE IF EXISTS password_resets',
            'DROP TABLE IF EXISTS login_attempts',
            'DROP TABLE IF EXISTS user_permissions',
            'DROP TABLE IF EXISTS role_permissions',
            'DROP TABLE IF EXISTS user_roles',
            'DROP TABLE IF EXISTS permissions',
            'DROP TABLE IF EXISTS roles',
            'DROP TABLE IF EXISTS users',
        ]);
    }
};
