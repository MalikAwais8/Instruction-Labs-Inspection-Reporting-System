# Phase 1 — Entity Relationship Diagram

Mermaid source is authoritative and renderable in GitHub, VS Code (Markdown Preview Mermaid) and Typora.

## 1. High-level map

```mermaid
erDiagram
    users ||--o{ user_roles : "holds"
    roles ||--o{ user_roles : "assigned via"
    roles ||--o{ role_permissions : "grants"
    permissions ||--o{ role_permissions : "referenced by"
    users ||--o{ user_permissions : "direct grant/deny"
    permissions ||--o{ user_permissions : "referenced by"

    blocks ||--o{ labs : "contains"
    blocks ||--o{ user_assignments : "scope"
    labs ||--o{ user_assignments : "scope"

    checklist_templates ||--o{ checklist_item_groups : "groups"
    checklist_templates ||--o{ checklist_items : "contains"
    checklist_item_groups ||--o{ checklist_items : "categorises"

    inspection_schedules ||--o{ schedule_slots : "defines periods"
    inspection_schedules ||--o{ schedule_labs : "includes labs"
    schedule_slots ||--o{ inspection_periods : "materialises"
    labs ||--o{ schedule_labs : "target"

    inspection_periods ||--o{ inspection_requirements : "demands"
    labs ||--o{ inspection_requirements : "requires"
    inspection_requirements ||--o{ inspections : "fulfilled by"
    inspections ||--o{ inspection_answers : "records"
    checklist_items ||--o{ inspection_answers : "answered"

    inspections ||--o{ damage_reports : "raises"
    damage_reports ||--o{ damage_status_history : "history"
    damage_reports ||--o{ damage_comments : "discussion"

    users ||--o{ inspections : "submits"
    users ||--o{ damage_reports : "reports"
    users ||--o{ report_shares : "shares"
    report_shares ||--o{ report_share_recipients : "sent to"
    users ||--o{ audit_logs : "actor"
```

## 2. Identity & access detail

```mermaid
erDiagram
    users {
        bigint id PK
        char uuid UK
        varchar full_name
        varchar email UK
        varchar employee_code
        varchar password_hash
        enum status
        tinyint is_system_owner
        datetime last_login_at
        datetime created_at
    }
    roles {
        bigint id PK
        varchar code UK
        varchar name
        tinyint is_system
        int hierarchy_level
    }
    permissions {
        bigint id PK
        varchar code UK
        varchar name
        varchar perm_group
        tinyint is_delegable
        tinyint is_system_level
    }
    user_roles {
        bigint id PK
        bigint user_id FK
        bigint role_id FK
        datetime assigned_at
        bigint assigned_by FK
    }
    role_permissions {
        bigint id PK
        bigint role_id FK
        bigint permission_id FK
        enum effect
        datetime granted_at
        bigint granted_by FK
    }
    user_permissions {
        bigint id PK
        bigint user_id FK
        bigint permission_id FK
        enum effect
        datetime granted_at
        bigint granted_by FK
    }
    users ||--o{ user_roles : ""
    roles ||--o{ user_roles : ""
    roles ||--o{ role_permissions : ""
    permissions ||--o{ role_permissions : ""
    users ||--o{ user_permissions : ""
    permissions ||--o{ user_permissions : ""
```

## 3. Structure, checklist and schedule detail

```mermaid
erDiagram
    blocks {
        bigint id PK
        varchar code UK
        varchar name
        tinyint is_active
        datetime deleted_at
    }
    labs {
        bigint id PK
        bigint block_id FK
        varchar code UK
        varchar name
        tinyint is_active
        tinyint requires_inspection
    }
    user_assignments {
        bigint id PK
        bigint user_id FK
        bigint block_id FK "nullable"
        bigint lab_id FK "nullable"
        date effective_from
        date effective_to
        tinyint is_active
    }
    checklist_templates {
        bigint id PK
        varchar code
        int version
        enum status
        tinyint is_default
    }
    checklist_item_groups {
        bigint id PK
        bigint template_id FK
        varchar name
        int sort_order
    }
    checklist_items {
        bigint id PK
        bigint template_id FK
        bigint group_id FK "nullable"
        varchar code
        text prompt
        enum response_type
        tinyint is_mandatory
        tinyint requires_damage_on_no
        int sort_order
        tinyint is_active
    }
    inspection_schedules {
        bigint id PK
        varchar name
        bigint template_id FK
        date active_from
        date active_to
        varchar timezone
        tinyint is_active
    }
    schedule_slots {
        bigint id PK
        bigint schedule_id FK
        tinyint weekday
        tinyint slot_no
        varchar label
        time opens_at
        time due_at
    }
    schedule_labs {
        bigint id PK
        bigint schedule_id FK
        bigint lab_id FK
        tinyint is_active
    }
    inspection_periods {
        bigint id PK
        bigint slot_id FK
        bigint schedule_id FK
        varchar cycle_key
        datetime opens_at
        datetime due_at
        datetime closes_at
        enum status
    }
    blocks ||--o{ labs : "contains"
    users ||--o{ user_assignments : "assigned to"
    blocks ||--o{ user_assignments : "block scope"
    labs ||--o{ user_assignments : "lab scope"
    checklist_templates ||--o{ checklist_item_groups : ""
    checklist_templates ||--o{ checklist_items : ""
    checklist_item_groups ||--o{ checklist_items : ""
    inspection_schedules ||--o{ schedule_slots : ""
    inspection_schedules ||--o{ schedule_labs : ""
    labs ||--o{ schedule_labs : ""
    schedule_slots ||--o{ inspection_periods : ""
```

## 4. Execution, damage and reporting detail

```mermaid
erDiagram
    inspection_requirements {
        bigint id PK
        bigint period_id FK
        bigint lab_id FK
        bigint assigned_exec_id FK
        enum status
        datetime due_at
        bigint submitted_inspection_id FK "nullable"
    }
    inspections {
        bigint id PK
        varchar reference_number UK
        bigint requirement_id FK
        bigint period_id FK
        bigint lab_id FK
        bigint block_id FK
        bigint template_id FK
        int template_version
        bigint inspector_id FK
        bigint assigned_exec_id FK
        int submission_no
        bigint reinspection_of_id FK "nullable"
        enum result
        datetime submitted_at
        text remarks
    }
    inspection_answers {
        bigint id PK
        bigint inspection_id FK
        bigint checklist_item_id FK
        varchar item_code_snapshot
        text item_prompt_snapshot
        varchar group_snapshot
        enum response
        tinyint is_failed
        tinyint damage_reported
    }
    damage_reports {
        bigint id PK
        varchar reference_number UK
        bigint inspection_id FK
        bigint inspection_answer_id FK "nullable"
        bigint lab_id FK
        bigint block_id FK
        enum severity
        enum status
        bigint assigned_to FK "nullable"
        bigint reported_by FK
        datetime reported_at
        datetime resolved_at
    }
    damage_status_history {
        bigint id PK
        bigint damage_report_id FK
        enum from_status
        enum to_status
        text note
        bigint changed_by FK
        datetime changed_at
    }
    damage_comments {
        bigint id PK
        bigint damage_report_id FK
        bigint author_id FK
        text body
    }
    report_generations {
        bigint id PK
        varchar report_type
        varchar format
        json filters
        bigint generated_by FK
        int row_count
    }
    report_shares {
        bigint id PK
        varchar reference_code UK
        bigint report_generation_id FK "nullable"
        varchar title
        enum access_mode
        datetime expires_at
        datetime revoked_at
    }
    report_share_recipients {
        bigint id PK
        bigint report_share_id FK
        bigint user_id FK "nullable"
        varchar email
        boolean can_download
        varchar token_hash
        datetime token_expires_at
    }
    inspection_periods ||--o{ inspection_requirements : ""
    labs ||--o{ inspection_requirements : ""
    users ||--o{ inspection_requirements : "assigned exec"
    inspection_requirements ||--o{ inspections : ""
    inspections ||--o{ inspection_answers : ""
    checklist_items ||--o{ inspection_answers : ""
    inspections ||--o{ damage_reports : ""
    damage_reports ||--o{ damage_status_history : ""
    damage_reports ||--o{ damage_comments : ""
    users ||--o{ report_shares : ""
    report_generations ||--o{ report_shares : ""
    report_shares ||--o{ report_share_recipients : ""
```

## 5. Cardinality & integrity rules (enforced by FK + code)

| Relationship | Rule | Enforcement |
|---|---|---|
| users ↔ roles | many-to-many | `user_roles` with unique `(user_id, role_id)`; a user may hold several roles. |
| roles/permissions | many-to-many with `effect` | `role_permissions.effect` ∈ `allow,deny`; `deny` wins inside a role set. |
| users ↔ permissions | direct override | `user_permissions.effect` ∈ `allow,deny`; **user-level deny beats every role grant**. |
| blocks → labs | one-to-many | `labs.block_id` FK `ON DELETE RESTRICT`; blocks are archived, not deleted. |
| assignment scope | XOR | `user_assignments` has exactly one of `block_id` / `lab_id` (CHECK constraint + service validation). |
| template → items | one-to-many, versioned | `checklist_templates(code, version)` unique; items belong to one template version only. |
| schedule → slot | one-to-many | `schedule_slots` = the two weekly periods (weekday 1–7, `slot_no` 1–2). |
| slot → period | one-to-many | `inspection_periods(slot_id, opens_at)` unique — idempotent generation. |
| period + lab → requirement | one-to-one | `inspection_requirements(period_id, lab_id)` unique. |
| requirement → inspection | one-to-many | `submission_no` distinguishes original (1) from reinspections (2..n); unique `(period_id, lab_id, submission_no)`. |
| inspection → answers | one-to-many | `inspection_answers(inspection_id, checklist_item_id)` unique; snapshots preserve wording. |
| inspection → damage | one-to-many | A failed item may raise several damage rows; `inspection_answer_id` links the triggering answer. |
| damage → history | one-to-many | Append-only; every status change writes one row. |
| report share → recipients | one-to-many | Each recipient is a user account and/or an email with an optional expiring token. |
| any entity → audit | one-to-many | `audit_logs.entity_type` + `entity_id` are polymorphic (no FK, kept for historical integrity). |

## 6. Deletion & archival policy

| Data | Policy |
|---|---|
| Users | Soft-delete (`deleted_at`) + `status = deactivated`; history preserved. |
| Blocks / Labs | Soft-delete (`deleted_at`); existing inspections, requirements and damage keep their FK links. |
| Checklist templates | Never deleted once used — `status = retired`. New wording = new version row. |
| Inspections / answers | Never deleted. Voiding sets `status = void` + reason; corrections create new rows linked by `corrects_inspection_id`. |
| Damage reports | `status = closed`; optional `is_archived` flag after SLA/closure. |
| Periods / requirements | Kept; superseded periods are closed, not deleted. |
| Audit logs | Append-only; no delete permission exists in the UI or the service layer. |
