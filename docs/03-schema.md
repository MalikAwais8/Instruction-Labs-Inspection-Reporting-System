# Phase 1 — Database Schema Plan

**Engine:** InnoDB · **Charset:** `utf8mb4` / `utf8mb4_unicode_ci` (portable across MySQL 8 and MariaDB 10.4+)
**Timestamps:** every `DATETIME(6)` value is stored in **UTC**. The connection pins `SET time_zone = '+00:00'`; the application renders in the configured university timezone (`general.timezone`, default `Asia/Karachi`).
**Identifiers:** `BIGINT UNSIGNED` surrogate PKs internally; business references (`reference_number`, `uuid`) are the only identifiers exposed in URLs where relevant.
**Portability rules applied:** no `DEFAULT` on JSON columns, no generated columns, no functional indexes, no MySQL-8-only collations, `DATETIME` (never `TIMESTAMP`) for business timestamps, `ON UPDATE CURRENT_TIMESTAMP(6)` used only for `updated_at` bookkeeping.

---

## 1. Table Inventory (32 tables)

| # | Table | Purpose | Group |
|---|---|---|---|
| 1 | `users` | Accounts, status, owner flag, login telemetry | Identity |
| 2 | `roles` | Role catalogue (4 built-ins + future) | Identity |
| 3 | `permissions` | Permission registry (code, group, delegability) | Identity |
| 4 | `user_roles` | user ↔ role assignment | Identity |
| 5 | `role_permissions` | role ↔ permission grants/denies | Identity |
| 6 | `user_permissions` | direct per-user grants/denies (delegation) | Identity |
| 7 | `login_attempts` | Authentication throttling & security telemetry | Identity |
| 8 | `password_resets` | Hashed, expiring reset tokens | Identity |
| 9 | `blocks` | University buildings | Structure |
| 10 | `labs` | Labs inside blocks | Structure |
| 11 | `user_assignments` | Executive → block/lab scope (effective dating) | Structure |
| 12 | `checklist_templates` | Versioned checklist headers | Checklist |
| 13 | `checklist_item_groups` | Equipment category grouping | Checklist |
| 14 | `checklist_items` | Individual questions (exact wording) | Checklist |
| 15 | `inspection_schedules` | Schedule header (template, dates, timezone) | Scheduling |
| 16 | `schedule_slots` | The two weekly inspection periods | Scheduling |
| 17 | `schedule_labs` | Labs included in a schedule + default executive | Scheduling |
| 18 | `inspection_periods` | Concrete dated periods | Scheduling |
| 19 | `inspection_requirements` | One required inspection per period × lab | Execution |
| 20 | `inspections` | Submitted inspection records | Execution |
| 21 | `inspection_answers` | Normalised answers + wording snapshots | Execution |
| 22 | `damage_reports` | Damage / maintenance issues | Maintenance |
| 23 | `damage_status_history` | Append-only status transitions | Maintenance |
| 24 | `damage_comments` | Discussion notes on an issue | Maintenance |
| 25 | `report_generations` | Export history (type, filters, row count) | Reporting |
| 26 | `report_shares` | Sharing records, expiry, revocation | Reporting |
| 27 | `report_share_recipients` | Recipients + optional expiring tokens | Reporting |
| 28 | `audit_logs` | Protected audit trail | Governance |
| 29 | `system_settings` | Runtime configuration (university, security, policy) | Governance |
| 30 | `sequences` | Race-safe reference counters | Governance |
| 31 | `notifications` | Optional in-app notifications (Phase 8) | Governance |
| 32 | `migrations` | Applied migration ledger | Governance |

---

## 2. Reference Data — Seeded Values

The rows below are produced by the seeders in `database/seeders/` (`php bin/console db:seed`, idempotent) and are also included in `it_lab_inspection_full.sql` so a fresh phpMyAdmin import starts from the same baseline.

### 2.1 Roles (`roles`)

| code | name | is_system | hierarchy_level | Notes |
|---|---|---|---|---|
| `it_executive` | IT Executive | 1 | 10 | Performs scheduled inspections of assigned labs. |
| `manager_it` | Manager IT | 1 | 20 | Operational oversight; grants are *not* automatic. |
| `director_it` | Director IT | 1 | 30 | Read-only leadership view by default. |
| `vice_chancellor` | Vice Chancellor | 1 | 35 | Separate read-only leadership role by default. |
| `system_administrator` | System Administrator | 1 | 40 | Initial highest-privilege role; the role row is permanent. |

`hierarchy_level` orders roles for display only; it is **not** used for authorisation (explicitness only).

### 2.2 Permission registry (`permissions`) — source of truth `config/permissions.php`

| code | group | delegable | owner-only |
|---|---|---|---|
| `blocks.view` / `blocks.manage` | structure | ✔ | – |
| `labs.view` / `labs.manage` | structure | ✔ | – |
| `assignments.view` / `assignments.manage` | structure | ✔ | – |
| `assignments.split` | structure | ✔ | – |
| `checklists.view` / `checklists.manage` | checklist | ✔ | – |
| `schedules.view` / `schedules.manage` | schedule | ✔ | – |
| `inspections.view_own` | inspections | ✔ | – |
| `inspections.view_all` | inspections | ✔ | – |
| `inspections.submit` | inspections | ✔ | – |
| `inspections.correct` | inspections | ✔ | – |
| `inspections.reinspect` | inspections | ✔ | – |
| `damage.view_own` / `damage.view_all` | damage | ✔ | – |
| `damage.manage` / `damage.assign` | damage | ✔ | – |
| `reports.view` / `reports.view_shared` / `reports.generate` / `reports.export` | reports | ✔ | – |
| `reports.share` / `reports.manage_shares` / `reports.delete_own` / `reports.delete_any` | reports | ✔ | – |
| `audit.view` | governance | ✔ | – |
| `users.view` / `users.manage` | administration | ✔ | – |
| `roles.view` | administration | ✔ | – |
| `roles.manage` | administration | ✔ | – |
| `permissions.delegate` | administration | ✔ (but grantable only by owner) | ✔ (owner-only) |
| `system.config` | administration | ✔ | – |
| `system.owner.manage` | administration | ✖ | ✔ |
| `audit.purge` | governance | ✖ | ✔ (v1: not exposed) |

### 2.3 Default role→permission seeds

Implemented in `database/seeders/RoleSeeder.php` (matrix also documented in `docs/04-permissions.md` §3). Permissions marked "(opt)" there are deliberately **not** granted by default: they can only be conferred by an explicit delegation.

| Role | Default permissions |
|---|---|
| `it_executive` | `blocks.view`, `labs.view`, `assignments.view`, `checklists.view`, `schedules.view`, `inspections.view_own`, `inspections.submit`, `damage.view_own`, `reports.view`, `reports.view_shared`, `reports.delete_own` |
| `manager_it` | all `*.view`, `inspections.correct`, `inspections.reinspect`, `damage.manage`, `damage.assign`, `reports.generate`, `reports.export`, `reports.share`, `reports.manage_shares`, `reports.delete_own` — **no** `users.manage`, `roles.manage`, `permissions.delegate`, `system.config`, `reports.delete_any` |
| `director_it` | all `*.view` (university-wide: `inspections.view_all`, `damage.view_all`), `reports.view_shared`, `reports.delete_own` — read-only shared-report view; `reports.generate`, `reports.export` and `reports.share` are grantable but **not** default |
| `vice_chancellor` | same default grant set as `director_it` — separate read-only leadership role |
| `system_administrator` | every permission in the registry except the owner-only floor rows it receives automatically as the owner (owner floor applies regardless of grants) |

### 2.4 `system_settings` seeds (defaults, editable in Admin → Settings)

Implemented in `database/seeders/SettingSeeder.php`. Session, throttling, password-policy and mail values are **not** duplicated here — they are read from the environment (`.env` → `config/security.php`, `config/mail.php`). Editing a value in Admin → Settings writes the override into `system_settings`, which then wins over the environment.

| key | value | type | category |
|---|---|---|---|
| `general.university_name` | `University IT Lab Inspection & Reporting System` | string | general |
| `general.timezone` | `Asia/Karachi` | string | general |
| `general.allowed_email_domains` | `cust.edu.pk` | string | general |
| `general.default_locale` | `en` | string | general |
| `general.phone_max_digits` | `11` | int | general |
| `inspection.damage_required_on_fail` | `1` | bool | inspection |
| `inspection.reinspection_blocks_completion` | `1` | bool | inspection |
| `inspection.retain_previous_assignee_access` | `0` | bool | inspection |
| `report.default_format` | `pdf` | string | report |
| `report.share_link_default_expiry_hours` | `168` | int | report |
| `report.pdf_monogram` | empty | string | report |
| `report.pdf_monogram_size` | `36` | int | report |
| `report.pdf_filter_period` | `1` | bool | report |
| `report.pdf_filter_block` | `0` | bool | report |
| `report.pdf_filter_lab` | `0` | bool | report |
| `report.pdf_filter_executive` | `0` | bool | report |
| `report.pdf_filter_status` | `0` | bool | report |
| `report.pdf_filter_result` | `0` | bool | report |
| `dashboard.chart.<key>.visibility` | `{"enabled":true,"mode":"all","user_ids":[]}` | json | dashboard |
| `internal.permission_version` | `0` (bumped on every permission change) | int | internal |

`general.phone_max_digits` is the live phone validation limit: changing it in Admin → Settings
immediately changes the digit cap enforced for user accounts and profiles. Acceptable values are
1–30, matching the `users.phone VARCHAR(30)` column; the default is 11 digits.

PDF exports use `report.pdf_monogram` instead of the web logo and render only the enabled
`report.pdf_filter_*` fields. The date range is the only field enabled by default and is
formatted as a short human-readable range.

Dashboard graph keys are defined in `App\Services\DashboardChartService`. Each visibility
record stores `enabled`, `mode` (`all` or `selected`) and an optional `user_ids` allowlist;
`mode = all` applies the graph's built-in role audience. Migrations 0024 and 0025 insert these
rows with `INSERT IGNORE`, so administrator choices survive later migrations. Lab workload is a
server-rendered ranked table with exact counts and a 100% mix bar (on-track, overdue, missed);
the other graphs, including the combined current-week overview, use local Chart.js canvases.

### 2.5 Checklist template seed

`database/seeders/ChecklistSeeder.php` creates one template — **IT Lab Standard Checklist v1** (`code = it_lab_standard`, `version = 1`, `is_active = 1`) with seven groups and 28 items covering computer systems, furniture, networking, multimedia, electrical safety, housekeeping and the general room. The two multimedia items are deliberately separate (see `docs/07-open-questions.md` Q1):

| code | wording | help text |
|---|---|---|
| `MLT-04` | Multimedia screen is OK. | Display/projector screen surface and its connection to the PC are working. |
| `MLT-05` | Multimedia equipment is OK. | Multimedia unit components (audio, speakers, input panel, cabling) are working. |

### 2.6 Initial owner account

`database/seeders/OwnerSeeder.php` (and `php bin/console admin:create`) creates the first system owner with `role = system_administrator`, `is_system_owner = 1`, `must_change_password = 1` and a temporary password printed once on the terminal. The seeder is idempotent: if an owner already exists it leaves the existing account untouched.

---

## 3. Full DDL

```sql
-- ---------------------------------------------------------------- 1. users
CREATE TABLE users (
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
  status              ENUM('pending','active','suspended','deactivated') NOT NULL DEFAULT 'pending',
  is_system_owner     TINYINT(1)    NOT NULL DEFAULT 0,
  timezone            VARCHAR(64)   NULL,
  language            VARCHAR(10)   NOT NULL DEFAULT 'en',
  failed_login_count  INT UNSIGNED NOT NULL DEFAULT 0,
  locked_until        DATETIME(6)   NULL,
  last_login_at       DATETIME(6)   NULL,
  last_login_ip       VARCHAR(45)   NULL,
  last_activity_at    DATETIME(6)   NULL,
  email_verified_at   DATETIME(6)   NULL,
  external_id         VARCHAR(120)  NULL,
  auth_provider       VARCHAR(30)   NOT NULL DEFAULT 'local',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------- 2. roles
CREATE TABLE roles (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------- 3. permissions
CREATE TABLE permissions (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code           VARCHAR(80)  NOT NULL,
  name           VARCHAR(120) NOT NULL,
  perm_group     VARCHAR(50)  NOT NULL,
  description    VARCHAR(255) NULL,
  is_system_level TINYINT(1)  NOT NULL DEFAULT 0,
  is_delegable   TINYINT(1)   NOT NULL DEFAULT 1,
  requires_owner TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order     INT          NOT NULL DEFAULT 0,
  created_at     DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at     DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uq_permissions_code (code),
  KEY idx_permissions_group (perm_group, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------- 4. user_roles
CREATE TABLE user_roles (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------- 5. role_permissions
CREATE TABLE role_permissions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id       BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  effect        ENUM('allow','deny') NOT NULL DEFAULT 'allow',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------- 6. user_permissions
CREATE TABLE user_permissions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  effect        ENUM('allow','deny') NOT NULL DEFAULT 'allow',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------- 7. login_attempts
CREATE TABLE login_attempts (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------- 8. password_resets
CREATE TABLE password_resets (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------ 9. blocks
CREATE TABLE blocks (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------- 10. labs
CREATE TABLE labs (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------- 11. user_assignments
CREATE TABLE user_assignments (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         BIGINT UNSIGNED NOT NULL,
  block_id        BIGINT UNSIGNED NULL,
  lab_id          BIGINT UNSIGNED NULL,
  assignment_type ENUM('block','lab') NOT NULL,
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
    (assignment_type = 'block' AND block_id IS NOT NULL AND lab_id IS NULL) OR
    (assignment_type = 'lab'   AND lab_id   IS NOT NULL AND block_id IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------- 12. checklist_templates
CREATE TABLE checklist_templates (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(50)  NOT NULL,
  version     INT          NOT NULL DEFAULT 1,
  name        VARCHAR(150) NOT NULL,
  description VARCHAR(255) NULL,
  status      ENUM('draft','active','retired') NOT NULL DEFAULT 'draft',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------- 13. checklist_item_groups
CREATE TABLE checklist_item_groups (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------- 14. checklist_items
CREATE TABLE checklist_items (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id          BIGINT UNSIGNED NOT NULL,
  group_id             BIGINT UNSIGNED NULL,
  code                 VARCHAR(40)  NOT NULL,
  prompt               TEXT         NOT NULL,
  help_text            TEXT         NULL,
  response_type        ENUM('yes_no','yes_no_na') NOT NULL DEFAULT 'yes_no',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------- 15. inspection_schedules
CREATE TABLE inspection_schedules (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(150) NOT NULL,
  description VARCHAR(255) NULL,
  template_id BIGINT UNSIGNED NOT NULL,
  timezone    VARCHAR(64)  NOT NULL DEFAULT 'Asia/Karachi',
  cycle_type  ENUM('weekly_fixed','weekly_custom') NOT NULL DEFAULT 'weekly_fixed',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------- 16. schedule_slots
CREATE TABLE schedule_slots (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------- 17. schedule_labs
CREATE TABLE schedule_labs (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------- 18. inspection_periods
CREATE TABLE inspection_periods (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  schedule_id  BIGINT UNSIGNED NOT NULL,
  slot_id      BIGINT UNSIGNED NOT NULL,
  cycle_key    VARCHAR(20)  NOT NULL,
  period_label VARCHAR(120) NOT NULL,
  opens_at     DATETIME(6)  NOT NULL,
  due_at       DATETIME(6)  NOT NULL,
  closes_at    DATETIME(6)  NOT NULL,
  status       ENUM('scheduled','open','closed') NOT NULL DEFAULT 'scheduled',
  created_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at   DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uq_periods_slot_open (slot_id, opens_at),
  KEY idx_periods_window (opens_at, due_at),
  KEY idx_periods_status (status, opens_at),
  CONSTRAINT fk_periods_schedule FOREIGN KEY (schedule_id) REFERENCES inspection_schedules (id) ON DELETE RESTRICT,
  CONSTRAINT fk_periods_slot FOREIGN KEY (slot_id) REFERENCES schedule_slots (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------- 19. inspection_requirements
CREATE TABLE inspection_requirements (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  period_id                BIGINT UNSIGNED NOT NULL,
  lab_id                   BIGINT UNSIGNED NOT NULL,
  block_id                 BIGINT UNSIGNED NOT NULL,
  assigned_exec_id         BIGINT UNSIGNED NULL,
  status                   ENUM('pending','submitted','overdue','missed','reinspection_required') NOT NULL DEFAULT 'pending',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- fk_requirements_submitted is added by ALTER TABLE after `inspections` exists (circular reference).

-- -------------------------------------------------------- 20. inspections
CREATE TABLE inspections (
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
  result                 ENUM('pass','fail','partial') NOT NULL DEFAULT 'pass',
  failed_count           INT            NOT NULL DEFAULT 0,
  no_count               INT            NOT NULL DEFAULT 0,
  na_count               INT            NOT NULL DEFAULT 0,
  total_count            INT            NOT NULL DEFAULT 0,
  remarks                TEXT           NULL,
  status                 ENUM('submitted','superseded','void') NOT NULL DEFAULT 'submitted',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Deferred constraint (circular FK): inspection_requirements.submitted_inspection_id -> inspections.id
ALTER TABLE inspection_requirements
  ADD CONSTRAINT fk_requirements_submitted FOREIGN KEY (submitted_inspection_id) REFERENCES inspections (id) ON DELETE SET NULL;

-- ------------------------------------------------- 21. inspection_answers
CREATE TABLE inspection_answers (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  inspection_id       BIGINT UNSIGNED NOT NULL,
  checklist_item_id   BIGINT UNSIGNED NOT NULL,
  item_code_snapshot  VARCHAR(40)  NOT NULL,
  item_prompt_snapshot TEXT        NOT NULL,
  group_snapshot      VARCHAR(120) NULL,
  item_sort_order     INT          NOT NULL DEFAULT 0,
  response            ENUM('yes','no','na') NOT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------- 22. damage_reports
CREATE TABLE damage_reports (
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
  severity              ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  status                ENUM('reported','under_review','in_progress','resolved','closed') NOT NULL DEFAULT 'reported',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------- 23. damage_status_history
CREATE TABLE damage_status_history (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  damage_report_id BIGINT UNSIGNED NOT NULL,
  from_status      ENUM('reported','under_review','in_progress','resolved','closed') NULL,
  to_status        ENUM('reported','under_review','in_progress','resolved','closed') NOT NULL,
  note             VARCHAR(500) NULL,
  changed_by       BIGINT UNSIGNED NOT NULL,
  changed_at       DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  created_at       DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  KEY idx_damage_history (damage_report_id, changed_at),
  CONSTRAINT fk_damage_history_damage FOREIGN KEY (damage_report_id) REFERENCES damage_reports (id) ON DELETE CASCADE,
  CONSTRAINT fk_damage_history_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------- 24. damage_comments
CREATE TABLE damage_comments (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  damage_report_id BIGINT UNSIGNED NOT NULL,
  author_id        BIGINT UNSIGNED NOT NULL,
  body             TEXT NOT NULL,
  created_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  KEY idx_damage_comments_damage (damage_report_id, created_at),
  CONSTRAINT fk_damage_comments_damage FOREIGN KEY (damage_report_id) REFERENCES damage_reports (id) ON DELETE CASCADE,
  CONSTRAINT fk_damage_comments_user FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------ 25. report_generations
CREATE TABLE report_generations (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  report_type    VARCHAR(60) NOT NULL,
  format         ENUM('pdf','csv','xlsx','json','share') NOT NULL DEFAULT 'pdf',
  filters        JSON        NULL,
  filters_hash   CHAR(64)    NULL,
  title          VARCHAR(180) NOT NULL,
  row_count      INT         NOT NULL DEFAULT 0,
  summary        JSON        NULL,
  generated_by   BIGINT UNSIGNED NULL,
  generated_by_name VARCHAR(190) NULL,
  generated_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  file_path      VARCHAR(255) NULL,
  file_checksum  CHAR(64)    NULL,
  duration_ms    INT         NOT NULL DEFAULT 0,
  deleted_at     DATETIME(6) NULL,
  deleted_by     BIGINT UNSIGNED NULL,
  delete_reason  VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_report_generations_type (report_type, generated_at),
  KEY idx_report_generations_user (generated_by, generated_at),
  KEY idx_report_generations_deleted (deleted_at, generated_at),
  CONSTRAINT fk_report_generations_user FOREIGN KEY (generated_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_report_generations_deleter FOREIGN KEY (deleted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------ 26. report_shares
CREATE TABLE report_shares (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_code       VARCHAR(30)   NOT NULL,
  report_generation_id BIGINT UNSIGNED NULL,
  report_type          VARCHAR(60)   NOT NULL,
  title                VARCHAR(180)  NOT NULL,
  description          VARCHAR(500)  NULL,
  filters              JSON          NULL,
  access_mode          ENUM('authenticated','token') NOT NULL DEFAULT 'authenticated',
  expires_at           DATETIME(6)   NULL,
  revoked_at           DATETIME(6)   NULL,
  revoked_by           BIGINT UNSIGNED NULL,
  revoke_reason        VARCHAR(255)  NULL,
  created_by           BIGINT UNSIGNED NULL,
  created_by_name      VARCHAR(190)  NULL,
  created_at           DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  view_count           INT           NOT NULL DEFAULT 0,
  last_viewed_at       DATETIME(6)   NULL,
  deleted_at           DATETIME(6)   NULL,
  deleted_by           BIGINT UNSIGNED NULL,
  delete_reason        VARCHAR(255)  NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_report_shares_code (reference_code),
  KEY idx_report_shares_created (created_at),
  KEY idx_report_shares_creator (created_by),
  KEY idx_report_shares_deleted (deleted_at, created_at),
  CONSTRAINT fk_report_shares_generation FOREIGN KEY (report_generation_id) REFERENCES report_generations (id) ON DELETE SET NULL,
  CONSTRAINT fk_report_shares_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_report_shares_revoker FOREIGN KEY (revoked_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_report_shares_deleter FOREIGN KEY (deleted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------- 27. report_share_recipients
CREATE TABLE report_share_recipients (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  report_share_id  BIGINT UNSIGNED NOT NULL,
  user_id          BIGINT UNSIGNED NULL,
  email            VARCHAR(190)  NULL,
  recipient_name   VARCHAR(150)  NULL,
  can_download     TINYINT(1)    NOT NULL DEFAULT 1,
  access_token_hash CHAR(64)     NULL,
  token_expires_at DATETIME(6)   NULL,
  token_revoked_at DATETIME(6)   NULL,
  first_viewed_at  DATETIME(6)   NULL,
  created_at       DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  KEY idx_share_recipients_share (report_share_id),
  KEY idx_share_recipients_user (user_id),
  KEY idx_share_recipients_email (email),
  CONSTRAINT fk_share_recipients_share FOREIGN KEY (report_share_id) REFERENCES report_shares (id) ON DELETE CASCADE,
  CONSTRAINT fk_share_recipients_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------- 28. audit_logs
CREATE TABLE audit_logs (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_id     BIGINT UNSIGNED NULL,
  actor_name   VARCHAR(150) NULL,
  actor_role   VARCHAR(80)  NULL,
  action       VARCHAR(80)  NOT NULL,
  entity_type  VARCHAR(60)  NULL,
  entity_id    VARCHAR(64)  NULL,
  entity_label VARCHAR(190) NULL,
  severity     ENUM('info','notice','warning','security') NOT NULL DEFAULT 'info',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------- 29. system_settings
CREATE TABLE system_settings (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  setting_key  VARCHAR(100) NOT NULL,
  setting_value TEXT       NULL,
  value_type   ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
  category     VARCHAR(50) NOT NULL DEFAULT 'general',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------- 30. sequences
CREATE TABLE sequences (
  name       VARCHAR(60) NOT NULL,
  value      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------- 31. notifications
CREATE TABLE notifications (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------- 32. migrations
CREATE TABLE migrations (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  migration       VARCHAR(190) NOT NULL,
  batch           INT         NOT NULL,
  execution_time_ms INT      NOT NULL DEFAULT 0,
  applied_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uq_migrations_name (migration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> **`CHECK` constraint portability (verified — see §8):** MariaDB 10.2+ **enforces** `CHECK` constraints (confirmed on the local 10.4.32: an invalid `user_assignments` row was rejected with error 4025). MySQL enforces them only from 8.0.16; on older MySQL they are parsed but ignored. The same rules are therefore *also* enforced in `AssignmentService` and `ValidationService` (defence in depth), which is the portable guarantee.
>
> **String-literal collation note (verified):** comparing a `CONVERT(... USING utf8mb4)` literal against a `utf8mb4_unicode_ci` column raises *ERROR 1267 Illegal mix of collations* unless an explicit `COLLATE utf8mb4_unicode_ci` is applied to both sides. Application code never compares free-text in SQL (comparisons happen in PHP), but any future SQL-side text comparison must add the explicit `COLLATE`.
>
> `JSON` columns are read/written through PHP `json_encode`/`json_decode`, never through vendor-specific JSON functions (MariaDB implements `JSON` as `LONGTEXT` + `json_valid` check; MySQL 8 as a native binary JSON type — both accept the same literal values).

---

## 4. Referential-integrity & delete policy

| Child → Parent | ON DELETE | Rationale |
|---|---|---|
| `user_roles.user_id` → `users` | CASCADE | Removing a (soft-deleted) account removes role links. |
| `user_roles.role_id` → `roles` | RESTRICT | A role in use cannot be deleted. |
| `role_permissions.*` → `roles`,`permissions` | CASCADE | Config rows are safe to purge with the parent. |
| `user_permissions.*` → `users` | CASCADE | Delegation rows follow the account. |
| `login_attempts.user_id` → `users` | SET NULL | Telemetry survives account removal. |
| `labs.block_id` → `blocks` | RESTRICT | Blocks are archived (`deleted_at`), never deleted. |
| `user_assignments.*` | CASCADE | Assignment scope is config. |
| `checklist_items.template_id` → `checklist_templates` | CASCADE | Items live inside a version. |
| `checklist_item_groups.template_id` | CASCADE | ditto |
| `schedule_slots/schedule_labs.schedule_id` → `inspection_schedules` | CASCADE | Schedule sub-resources. |
| `inspection_periods.schedule_id/slot_id` | RESTRICT | Periods are historical facts. |
| `inspection_requirements.period_id` | CASCADE | Requirement is derived data. |
| `inspection_requirements.lab_id/block_id` | RESTRICT | Labs/blocks archived, not deleted. |
| `inspection_requirements.submitted_inspection_id` → `inspections` | SET NULL | Circular FK (inspection also references the requirement) — added by `ALTER TABLE` **after** `inspections` is created. |
| `inspections.*` (period, schedule, slot, block, lab, template, inspector) | RESTRICT | Never lose an inspection. |
| `inspections.reinspection_of_id` / `corrects_inspection_id` | SET NULL | Self-reference; link is historical, not structural. |
| `inspection_answers.inspection_id` | CASCADE | Answers die only with their inspection (never deleted). |
| `inspection_answers.checklist_item_id` | RESTRICT | Item wording history is protected by snapshots. |
| `damage_reports.inspection_id` | RESTRICT | Damage outlives inspection edits. |
| `damage_reports.*_id` (block/lab/item/people) | RESTRICT / SET NULL | People links nullable; block/lab protected. |
| `damage_status_history.damage_report_id` | CASCADE | History belongs to the issue. |
| `report_shares.report_generation_id` | SET NULL | Legacy safety net; new shares always carry a source generation id. |
| `report_generations.generated_by` / `report_shares.created_by` | SET NULL | Report history survives account removal; names are snapshotted. |
| `report_share_recipients.report_share_id` | CASCADE | Recipients follow the share. |
| `audit_logs.actor_id` | SET NULL | Audit survives account removal. |

**Hard rule:** no application code performs `DELETE` on `inspections`, `inspection_answers`, `damage_reports`, `damage_status_history`, `audit_logs`, `inspection_periods`, `report_generations` or `report_shares`. Report lifecycle actions use `deleted_at` soft deletion; deleting a generation also soft-deletes its shares so recipients lose access immediately. Only `status` transitions, `void`, `revoke`, `is_archived` and `deleted_at` are used.

---

## 5. Indexing strategy for reporting & filtering

| Query pattern | Index |
|---|---|
| Requirements for a period / status board | `uq_requirements_period_lab`, `idx_requirements_status`, `idx_requirements_exec` |
| Register filtered by lab + period | `idx_inspections_lab_period` |
| Register filtered by date range | `idx_inspections_submitted_at`, `idx_inspections_block` |
| Register filtered by inspector | `idx_inspections_inspector` |
| Register filtered by result/status | `idx_inspections_result`, `idx_inspections_status` |
| Executive compliance (exec × date range) | `idx_inspections_assignment` |
| Failure analysis per checklist item | `idx_answers_item_failed` |
| Damage board (status × severity) | `idx_damage_status`, `idx_damage_lab`, `idx_damage_assigned` |
| Audit viewer (actor/action/date) | `idx_audit_actor`, `idx_audit_action`, `idx_audit_created` |
| Login throttle (identifier/IP window) | `idx_login_attempts_identifier`, `idx_login_attempts_ip` |
| Permission lookups | `uq_user_roles`, `uq_role_permissions`, `uq_user_permissions` |

All list endpoints use **keyset-free offset pagination** (`LIMIT/OFFSET`) with a `COUNT(*)` companion query, capped at 100 rows/page; sort columns are resolved through an allow-list map (never interpolated raw).

---

## 6. Consistency & transaction boundaries

| Operation | Transaction scope |
|---|---|
| Inspection submission | `BEGIN` → lock requirement row (`SELECT … FOR UPDATE`) → allocate `submission_no` → allocate reference (sequence) → insert inspection → insert answers → insert damage + history → update requirement → audit → `COMMIT`. Any failure → `ROLLBACK` (nothing partially persisted). |
| Damage creation from an inspection | Same transaction as the inspection (damage is part of the submitted record). |
| Damage status change | Own transaction: update row + append history + audit. |
| Permission grant/revoke | Own transaction: upsert `user_permissions`/`role_permissions` + audit. |
| User creation / role assignment | Own transaction: user + roles + audit. |
| Period generation | Idempotent, per-period transaction with `INSERT … ON DUPLICATE KEY` style guards. |
| CSV/PDF export | Read-only; no transaction (consistent-enough snapshot via a single SELECT). |

Reference allocation is race-safe inside a transaction:

```sql
UPDATE sequences SET value = LAST_INSERT_ID(value + 1) WHERE name = 'inspection:2026';
-- then
SELECT LAST_INSERT_ID();  -- 1, 2, 3 … → INS-2026-00001
```

---

## 7. Migration strategy

* Numbered, forward-only files in `database/migrations/`: `0001_create_users_table.php`, `0002_create_rbac_tables.php`, … Each migration is a class with `up()`/`down()` and is recorded in `migrations` with its batch.
* `php bin/console migrate` applies pending migrations in order inside a transaction per migration (DDL is auto-committed in MySQL — the tool therefore records each migration only after success and warns that `down()` is best-effort).
* `php bin/console migrate:status` prints applied/pending.
* `php bin/console db:seed --class=DemoSeeder` loads optional demo data (never in production; guarded by `--allow-demo` and `APP_ENV`).
* `database/schema.sql` is a generated snapshot for reviewers and for fresh manual installs; it is **not** used at runtime.
* Upgrade path for a live deployment: `backup:create` → `migrate` → smoke test → keep the backup until the next full cycle is verified.

---

## 8. Phase 1 Schema Verification Log

The DDL in §3 was executed against a **real MariaDB 10.4.32 server** (the local XAMPP binaries, an isolated throwaway instance on port 3307 with its own temporary datadir, separate from every existing local database). Results:

| # | Check | Result |
|---|---|---|
| 1 | Full 32-table DDL applies on a clean schema | **PASS** (after the fix in §9) |
| 2 | Objects created | 32 tables, **69** foreign-key constraints, **56** unique indexes, all `ENGINE=InnoDB`, `utf8mb4_unicode_ci` |
| 3 | `DATETIME(6)` precision + `ON UPDATE CURRENT_TIMESTAMP(6)` on `updated_at` | **PASS** |
| 4 | `CHECK chk_assignments_scope` (block XOR lab) | **PASS** — invalid row rejected (error 4025); CHECK *is* enforced on MariaDB 10.4 |
| 5 | `CHECK chk_slots_weekday` (1–7) | **PASS** — `weekday = 8` rejected |
| 6 | FK enforcement (`fk_labs_block`, `fk_answers_inspection`, `fk_damage_history_damage`, `fk_audit_actor`, …) | **PASS** — orphan inserts rejected with error 1452 |
| 7 | Unique `uq_inspections_submission (period_id, lab_id, submission_no)` | **PASS** — duplicate rejected with error 1062 |
| 8 | Authorised reinspection (`submission_no = 2`, `reinspection_of_id` set) | **PASS** — second linked record accepted |
| 9 | Deferred FK `inspection_requirements.submitted_inspection_id → inspections.id` | **PASS** — link resolves after the `ALTER TABLE` |
| 10 | Race-safe reference allocation (`UPDATE sequences SET value = LAST_INSERT_ID(value+1)`) | **PASS** — produced `INS-2026-00001` / `DMG-2026-00001` |
| 11 | **Transactional integrity** — inspection + answer + damage + history + audit inserted, then `ROLLBACK` | **PASS** — all 9 affected tables back to zero rows |
| 12 | `JSON` column storage + `JSON_VALID()` | **PASS** |
| 13 | utf8mb4 storage incl. 4-byte emoji (VARCHAR and TEXT snapshot columns) | **PASS** — stored bytes `D8A7D8B1D8AFD98820D8A8D984D8A7DAA920F09F8FAB` = 11 chars / 22 bytes, byte-identical to PHP's `UTF-8` encoding, exact round-trip match = 1 |
| 14 | `ON DELETE CASCADE` from template → items | **PASS** |
| 15 | UTC session pin (`SET time_zone = '+00:00'`) | **PASS** — `NOW(6)` = `UTC_TIMESTAMP(6)` |

The throwaway instance and its temporary data directory were removed after verification; no existing local database was touched.

## 9. Defect Found & Fixed During Verification

**Defect.** `inspection_requirements` declared `submitted_inspection_id BIGINT UNSIGNED` with `FOREIGN KEY (submitted_inspection_id) REFERENCES inspections (id)`, while `inspections` also references `inspection_requirements`. Creating the tables in document order failed with:

```
ERROR 1005 (HY000) at line 362: Can't create table `inspection_requirements`
(errno: 150 "Foreign key constraint is incorrectly formed")
Referenced table `inspections` not found in the data dictionary
```

**Fix (applied to §3).** The FK is now added by a deferred `ALTER TABLE` after `inspections` exists:

```sql
ALTER TABLE inspection_requirements
  ADD CONSTRAINT fk_requirements_submitted FOREIGN KEY (submitted_inspection_id) REFERENCES inspections (id) ON DELETE SET NULL;
```

**Migration implication for Phase 2** — the migration runner must create tables in this order and apply the `ALTER TABLE` as a separate step inside the same migration file:

1. `inspection_requirements` (without `fk_requirements_submitted`)
2. `inspections`
3. `ALTER TABLE inspection_requirements ADD CONSTRAINT fk_requirements_submitted …`

The same "deferred constraint" pattern is required for any future circular reference.
