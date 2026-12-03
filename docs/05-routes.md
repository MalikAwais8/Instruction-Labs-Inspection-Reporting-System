# Phase 1 — Route List & Protected Actions

All routes are defined in `routes/web.php` as an array; `App\Support\Router` resolves `{param}` placeholders (with optional regex constraints) and dispatches to `Controller@method` with the middleware stack below.

**Global middleware (every request, in order)**

`SessionMiddleware` → `SecurityHeadersMiddleware` → `CsrfMiddleware` (state-changing verbs only) → `AuthMiddleware` (except `guest` routes) → `PermissionMiddleware` (per-route permission) → controller.

**Conventions**

* HTTP verbs only (`GET`/`POST`); no PUT/DELETE to keep shared-hosting compatibility.
* Every POST requires a valid CSRF token → otherwise **419** (re-render with the error).
* Unauthenticated access to a protected route → **302** to `/login?redirect=<path>`.
* Authenticated but unauthorised → **403** page (or **404** when the record is outside the user's assignment scope, to avoid disclosing existence).
* All redirects use `route()` (named routes), never raw strings.
* `permission` column lists the permission(s) required; `A|B` means *any of*; `public` = no auth; `guest` = redirect if already signed in.

---

## 1. Public / Authentication

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/` | `home` | public | Redirects to the role's landing page (`/executive`, `/manager`, `/dashboard`, `/admin`). |
| GET | `/login` | `auth.login.form` | guest | Rate-limit notice is generic. |
| POST | `/login` | `auth.login` | guest | Rate-limited; generic failure message; session ID regenerated on success. |
| POST | `/logout` | `auth.logout` | authenticated | CSRF-protected; session invalidated server-side, cookie cleared. |
| GET | `/forgot-password` | `auth.forgot.form` | guest | Mail disabled → admin-assisted reset instructions. |
| POST | `/forgot-password` | `auth.forgot` | guest | Always shows the same confirmation; creates a `password_resets` row (hashed token) when mail is enabled. |
| GET | `/reset-password/{token}` | `auth.reset.form` | guest | Token is hashed and looked up; expired/used tokens are rejected. |
| POST | `/reset-password` | `auth.reset` | guest | Validates strength, sets `must_change_password`, invalidates other sessions. |
| GET | `/install` | `install.form` | public (locked) | Only available while `storage/install.lock` is absent. |
| POST | `/install` | `install.run` | public (locked) | Creates the **first System Administrator** (owner flag), seeds roles/permissions, writes the lock file. |
| GET | `/health` | `health` | public | JSON liveness probe: DB connectivity + app version (no secrets). |

## 2. Dashboards

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/dashboard` | `dashboard.index` | authenticated | Role-aware landing page (executive/manager/director/admin variants). |
| GET | `/executive` | `executive.dashboard` | `inspections.view_all\|reports.view` | Read-only leadership dashboard (completion, block compliance, trends, shared reports). |
| GET | `/manager` | `manager.dashboard` | `inspections.view_all` | University-wide operations dashboard. |
| GET | `/admin` | `admin.dashboard` | `users.view\|roles.view\|system.config` | Admin console landing (cards + recent audit + system health). |

## 3. Inspections (execution)

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/inspections/start` | `inspections.start` | `inspections.submit` | Query: `lab`, `period` (optional). Server resolves the active period and verifies assignment. |
| POST | `/inspections` | `inspections.store` | `inspections.submit` | Transactional submission; CSRF; answers validated server-side. |
| GET | `/inspections` | `inspections.mine` | `inspections.view_own` | Personal history with filters + pagination. |
| GET | `/inspections/{id}` | `inspections.show` | `inspections.view_own\|inspections.view_all` | Scoped lookup; shows snapshot wording, damage, audit trail of the record. |
| GET | `/inspections/{id}/print` | `inspections.print` | `inspections.view_own\|inspections.view_all` | Printable A4 view (print CSS, no app chrome). |
| POST | `/inspections/{id}/correct` | `inspections.correct` | `inspections.correct` | Creates a **linked correction record**; the original is retained and marked superseded. |
| POST | `/inspections/{id}/reinspect` | `inspections.reinspect` | `inspections.reinspect` | Sets the requirement to `reinspection_required` only while the slot's catch-up window is still open; the window is re-checked inside the write. |
| POST | `/inspections/{id}/void` | `inspections.void` | `inspections.correct` + reauth | Marks a record void with a reason (never deletes). |

## 4. Damage & maintenance

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/damage` | `damage.index` | `damage.view_all` | University-wide damage board with severity/status filters. |
| GET | `/damage/mine` | `damage.mine` | `damage.view_own` | Damage linked to the user's own inspections. |
| GET | `/damage/{id}` | `damage.show` | `damage.view_own\|damage.view_all` | Shows full status history, comments and the linked inspection. |
| POST | `/damage` | `damage.store` | `inspections.submit\|damage.manage` | Additional damage raised outside a failed item (allowed even when the answer is Yes). |
| POST | `/damage/{id}/status` | `damage.transition` | `damage.manage` | Validated lifecycle transition; appends to `damage_status_history` + audit. |
| POST | `/damage/{id}/assign` | `damage.assign` | `damage.assign` | Assigns an owner with an optional due date. |
| POST | `/damage/{id}/comment` | `damage.comment` | `damage.view_own\|damage.view_all` | Adds a note to the issue thread. |

## 5. Operations (Manager IT)

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/operations/inspections` | `operations.register` | `inspections.view_all` | Searchable, sortable, paginated register; filters: date range, period, block, lab, executive, checklist item, status, failed-only, damage status. |
| GET | `/operations/inspections/{id}` | `operations.register.show` | `inspections.view_all` | Detail with answers, damage and linked re-inspections. |
| GET | `/operations/periods` | `operations.periods` | `inspections.view_all` | Period board: pending / submitted / overdue / missed / reinspection-required per lab. |
| GET | `/operations/executives` | `operations.compliance` | `inspections.view_all` | Executive compliance by assigned workload. |
| GET | `/operations/damage` | `operations.damage` | `damage.view_all` | Damage register with severity, ageing and status. |

## 6. Reports, exports and sharing

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/reports` | `reports.index` | `reports.view` | Report catalogue, visible shares and generation history; icon actions and bulk delete controls. “Share this view” uses a one-time, per-user session token (`share_view`) instead of exposing filter values in the URL. |
| GET | `/reports/recipients/search?q=…` | `reports.recipients.search` | `reports.share` (plus `reports.generate` in the controller) | JSON type-ahead for share recipients; empty `q` returns no results. |
| GET | `/reports/{type}` | `reports.weekly` … `reports.quick_assets` | `reports.generate` | Eight live report screens. Applied filters are read from the signed-in user's per-report session slot, never from the URL, so another executive cannot inherit them. |
| POST | `/reports/filters` | `reports.apply_filters` | `reports.generate` | Saves filter values (shown as `dd/mm/yyyy` with a calendar picker) for this user and report type, then redirects to the clean report URL. |
| GET | `/reports/export/csv` | `reports.export.csv` | `reports.export` | CSV download from the user's saved filters, or from a shared snapshot when `share_id` is present. Dates are never included in the URL; recorded in generation history. |
| GET | `/reports/export/pdf` | `reports.export.pdf` | `reports.export` | Same filter handling as CSV; recorded in generation history. |
| POST | `/reports/share` | `reports.share` | `reports.share` + `reports.generate` | Creates a source generation record, share record and recipients. Blank/omitted From or To defaults to the report centre's 30-day window through today. |
| GET | `/reports/share/{id}` | `reports.share.view` | `reports.view_shared` | Recipient/creator/manager view of a shared report. The page offers a share-specific PDF download to every authorised recipient. |
| GET | `/reports/share/{id}/export/pdf` | `reports.share.export_pdf` | `reports.view_shared` | Downloads the frozen shared view as PDF. Does not require `reports.export`, so Director IT and Vice Chancellor recipients can export reports shared with them; revoked, expired and deleted shares are denied. |
| POST | `/reports/share/{id}/revoke` | `reports.share.revoke` | `reports.manage_shares` or `reports.share` | Immediate revocation. |
| POST | `/reports/generation/{id}/delete` | `reports.generation.delete` | `reports.delete_own` or `reports.delete_any` | Soft-deletes a generated report and all shares created from it. |
| POST | `/reports/share/{id}/delete` | `reports.share.delete` | `reports.delete_own` or `reports.delete_any` | Soft-deletes one share. |
| POST | `/reports/generation/bulk-delete` | `reports.generation.bulk_delete` | `reports.delete_own` or `reports.delete_any` | Soft-deletes selected generated reports; ownership is rechecked per id in a transaction. |
| POST | `/reports/share/bulk-delete` | `reports.share.bulk_delete` | `reports.delete_own` or `reports.delete_any` | Soft-deletes selected shares; ownership is rechecked per id in a transaction. |

**Report types** (identical filter set, server-side validated):

| key | Title | Primary filters |
|---|---|---|
| `weekly-summary` | Weekly Inspection Summary | week, block, lab |
| `block-wise` | Block-wise Inspection Report | date range, block |
| `lab-history` | Lab Inspection History | lab, date range |
| `inspection-detail` | Detailed Inspection Report | inspection reference, lab, date range |
| `damage` | Damage & Maintenance Report | date range, lab, severity, status |
| `item-failure` | Checklist-item Failure Analysis | date range, template, item |
| `executive-compliance` | Executive Inspection-compliance Report | date range, executive |
| `outstanding` | Outstanding / Overdue / Missed Inspections | period, block, lab, status |

## 7. Administration

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| **Users** |||||
| GET | `/admin/users` | `admin.users.index` | `users.view` | Search + pagination + effective-permission column. |
| POST | `/admin/users` | `admin.users.store` | `users.manage` + reauth | Creates account, assigns roles; temporary password shown once. |
| GET | `/admin/users/{id}` | `admin.users.show` | `users.view` | Profile, roles, assignments, effective permissions, audit history. |
| GET | `/admin/users/{id}/edit` | `admin.users.edit` | `users.manage` | Edit form. |
| POST | `/admin/users/{id}` | `admin.users.update` | `users.manage` | Profile fields (never role/permission via this form). |
| POST | `/admin/users/{id}/roles` | `admin.users.roles` | `roles.manage` **or** `users.manage` | Role assignment; role IDs re-validated server-side. |
| POST | `/admin/users/{id}/permissions` | `admin.users.permissions` | `permissions.delegate` | **Delegated administration** — per-user allow/deny toggles. |
| POST | `/admin/users/{id}/status` | `admin.users.status` | `users.manage` + reauth | Activate / suspend / deactivate; last-owner guard applies. |
| POST | `/admin/users/{id}/password` | `admin.users.password` | `users.manage` + reauth | Administrator-managed reset (fallback when mail is disabled). |
| GET | `/admin/users/{id}/effective-permissions` | `admin.users.effective` | `users.view` | Matrix view with sources. |
| **Roles & permissions** |||||
| GET | `/admin/roles` | `admin.roles.index` | `roles.view` | Role list + permission sets. |
| POST | `/admin/roles` | `admin.roles.store` | `roles.manage` | Creates a non-system role. |
| POST | `/admin/roles/{id}` | `admin.roles.update` | `roles.manage` | Rename/describe. |
| POST | `/admin/roles/{id}/permissions` | `admin.roles.permissions` | `roles.manage` + reauth | Role-level delegation; shows affected users. |
| GET | `/admin/permissions` | `admin.permissions.index` | `roles.view\|permissions.delegate` | Registry + who holds each permission. |
| POST | `/admin/permissions/grant` | `admin.permissions.grant` | `permissions.delegate` + reauth | Delegation with guard-rails (G1–G12). |
| POST | `/admin/permissions/revoke` | `admin.permissions.revoke` | `permissions.delegate` + reauth | Immediate revocation. |
| **Structure** |||||
| GET/POST | `/admin/blocks` | `admin.blocks.*` | `blocks.view` / `blocks.manage` | List, create, edit, archive (`deleted_at`, never hard-delete). |
| GET/POST | `/admin/labs` | `admin.labs.*` | `labs.view` / `labs.manage` | Labs nested under blocks; `requires_inspection` flag. |
| GET/POST | `/admin/assignments` | `admin.assignments.*` | `assignments.view` / `assignments.manage` | Executive ↔ block/lab, effective-dated. |
| GET/POST | `/admin/assignments/split` | `admin.assignments.split*` | `assignments.split` | Split a large quick lab into consecutive PC ranges (administrator-gated, delegable). |
| **Checklists** |||||
| GET | `/admin/checklists` | `admin.checklists.index` | `checklists.view` | Template versions + status. |
| POST | `/admin/checklists` | `admin.checklists.store` | `checklists.manage` | New template (code + name). |
| GET | `/admin/checklists/{id}/items` | `admin.checklists.items` | `checklists.view` | Items, groups, ordering, activation. |
| POST | `/admin/checklists/{id}/items` | `admin.checklists.items.store` | `checklists.manage` | Add item (code, prompt, response type, mandatory, damage-on-no). |
| POST | `/admin/checklists/{id}/items/{itemId}` | `admin.checklists.items.update` | `checklists.manage` | Edit item **only if the template is draft**; otherwise a new version must be created. |
| POST | `/admin/checklists/{id}/items/reorder` | `admin.checklists.items.reorder` | `checklists.manage` | Bulk reorder (sort_order). |
| POST | `/admin/checklists/{id}/clone` | `admin.checklists.clone` | `checklists.manage` | Creates the next version (preserves history). |
| POST | `/admin/checklists/{id}/activate` | `admin.checklists.activate` | `checklists.manage` | Activates a version; retires the previous one. |
| **Schedule** |||||
| GET | `/admin/schedules` | `admin.schedules.index` | `schedules.view` | Schedules, slots, target labs, assigned executives. |
| POST | `/admin/schedules` | `admin.schedules.store` | `schedules.manage` | Create schedule (template, active dates, timezone). |
| POST | `/admin/schedules/{id}/slots` | `admin.schedules.slots` | `schedules.manage` | The two weekly periods: weekday, slot no, label, opens/due time. |
| POST | `/admin/schedules/{id}/labs` | `admin.schedules.labs` | `schedules.manage` | Include/exclude labs, set default executive. |
| POST | `/admin/schedules/{id}/generate` | `admin.schedules.generate` | `schedules.manage` | Materialise periods + requirements for N weeks (idempotent). |
| **Settings** |||||
| GET | `/admin/settings` | `admin.settings.index` | `system.config` | Grouped settings form; sensitive values masked. |
| POST | `/admin/settings` | `admin.settings.update` | `system.config` + reauth | Validated, typed, audited writes. |
| POST | `/admin/settings/pdf-monogram` | `admin.settings.pdf-monogram` | `system.config` | Upload the dedicated PDF monogram. |
| POST | `/admin/settings/pdf-monogram/appearance` | `admin.settings.pdf-monogram.appearance` | `system.config` | Save the PDF monogram print size. |
| POST | `/admin/settings/pdf-monogram/remove` | `admin.settings.pdf-monogram.remove` | `system.config` | Remove the PDF monogram. |
| POST | `/admin/settings/pdf-filters` | `admin.settings.pdf-filters` | `system.config` | Choose which filters appear in PDF exports. |
| POST | `/admin/settings/charts` | `admin.settings.charts.update` | `system.config` + reauth | Enable/disable dashboard graphs and set all-users or per-user visibility. |
| GET | `/media/branding/monogram/{file}` | `media.monogram` | public | Serves the active PDF monogram from private storage. |
| **Audit** |||||
| GET | `/admin/audit-logs` | `admin.audit.index` | `audit.view` | Filter by actor, action, entity, severity, date; read-only, paginated. |
| GET | `/admin/audit-logs/{id}` | `admin.audit.show` | `audit.view` | Full entry with change diff. |
| **Damage administration** |||||
| GET | `/admin/damage/settings` | `admin.damage.settings` | `system.config` | Severity mapping, SLA defaults, auto-archive age. |

## 8. Profile & self-service

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/profile` | `profile.show` | authenticated | Own profile + roles + assignments + effective permissions. |
| POST | `/profile` | `profile.update` | authenticated | Own name/phone only; role/email changes require admin. |
| POST | `/profile/password` | `profile.password` | authenticated + reauth | Change own password (current password required). |

## 9. Guides & guidelines

| Method | Path | Name | Permission | Notes |
|---|---|---|---|---|
| GET | `/guidelines` | `guidelines.index` | authenticated + Guidelines visibility | Consolidated reference for the guidance previously shown inline on operational pages; administrators bypass the visibility switch. |
| GET | `/guides/executive` | `guides.executive` | authenticated + guide visibility | Step-by-step executive workflow. |
| GET | `/guides/authority` | `guides.authority` | authenticated + guide visibility | Reporting and oversight workflow. |
| GET | `/admin/guide` | `admin.guide` | authenticated (admin only in controller) | System administrator guide. |
| GET | `/admin/walkthrough` | `admin.walkthrough` | authenticated (admin only in controller) | Administrator demo/presentation script. |

## 10. CLI commands (`php bin/console …`)

| Command | Purpose |
|---|---|
| `install` | Interactive first-run bootstrap (DB, tables, seed, first admin). |
| `migrate` / `migrate:status` / `migrate:rollback` | Apply / inspect / revert migrations. |
| `db:seed [--class=DemoSeeder]` | Seed roles, permissions, checklist, optional demo data. |
| `admin:create` | Create a system administrator non-interactively (email + password via prompt/env). |
| `admin:reset-password` | Administrator-managed password reset (no mail dependency). |
| `periods:generate --weeks=8` | Materialise inspection periods + requirements (cron-friendly). |
| `permissions:sync` | Sync `permissions` rows from `config/permissions.php`. |
| `assets:publish` | Copy Bootstrap/Chart.js from Composer vendor into `public/assets/vendor`. |
| `backup:create` / `backup:restore` / `backup:verify` | mysqldump backup, restore and integrity verification. |
| `audit:prune --days=3650` | Housekeeping (owner-only; disabled by default). |
| `health` | DB + storage permissions + version report. |

---

## 11. Status codes & error semantics

| Situation | Response |
|---|---|
| Unknown path | 404 error page (no stack trace in production) |
| Not signed in, protected route | 302 → `/login?redirect=…` |
| Signed in, missing permission | 403 page (with `audit.view`-free explanation) |
| Record outside assignment scope | 404 (existence not disclosed) |
| Missing/expired CSRF token | 419 + re-render with a fresh token |
| Session idle timeout exceeded | 302 → `/login` with "Session expired" notice |
| Account suspended/deactivated | 403 on next request + forced logout |
| Validation failure | 422-style re-render with field errors (server-side messages) |
| Unexpected error | 500 generic page; details only in `storage/logs/app-YYYY-MM.log` |
