# Phase 1 — Architecture Proposal

**Project:** University IT Lab Inspection & Reporting System (`it-lab-inspection`)
**Version:** 1.0 (design baseline)
**Date:** 2026-10-21

---

## 1. Design Goals & Non-Goals

### Goals

1. **Modular, not monolithic.** Controllers, services, repositories, views, migrations and CLI tooling are separated by directory and by responsibility. No single file exceeds ~600 lines; business logic lives in services, never in views or controllers.
2. **Zero hardcoded university data.** Blocks, labs, executives, inspection days, checklist wording, thresholds and permission sets all live in the database and are administered through the dashboard.
3. **Server-side authorisation on everything.** Every route, every record lookup, every download and every export passes through an explicit permission check. UI visibility is a convenience, never a control.
4. **Portable.** Runs on Windows/XAMPP, shared hosting, a university Linux/Apache server and later a VPS without code changes. Configuration is environment-driven; no domain names or absolute paths in code.
5. **History is immutable.** Submitted inspections, the exact checklist wording used, and their answers are preserved verbatim. Corrections create new linked records; old ones are never rewritten.
6. **Degradable.** No cron, no mail server, no CDN, no Node runtime, and no paid API is required for core operation. Charts degrade to tables; email degrades to admin-mediated workflows.

### Non-goals (v1)

* No native mobile app (responsive web only).
* No LDAP/SSO implementation (integration points reserved: `users.external_id`, `users.auth_provider`).
* No geospatial/asset-inventory module.
* No scheduled PDF e-mailing on the critical path (manual sharing is v1; optional `notifications` queue is provided for v2).
* No multi-tenancy (single university instance per deployment; university name is configurable).

---

## 2. Technology Stack & Compatibility Decisions

| Layer | Choice | Notes |
|---|---|---|
| Language | **PHP 8.0+ syntax baseline, 8.2/8.3/8.4 recommended** | Code avoids 8.1+-only syntax (enums, `readonly`, `never`, first-class callables) so it runs on the local XAMPP box *and* modern production servers. A runtime check warns below 8.2. |
| Database | **MySQL 8.0+ / MariaDB 10.4+** | Portable DDL only: `utf8mb4_unicode_ci` (not MySQL-8-only `_0900_ai_ci`), no generated columns, no functional indexes. |
| DB access | **PDO + prepared statements only** | `ATTR_EMULATE_PREPARES => false`, `ERRMODE_EXCEPTION`, `SET time_zone = '+00:00'` on connect. |
| Front-end | **Bootstrap 5.3 + vanilla JS + Chart.js 4** | Vendored locally under `public/assets/vendor/` (see §7). No CDN at runtime. |
| PDF | **dompdf/dompdf (Composer)** | Pure PHP, no headless browser, works on shared hosting. |
| CSV | Native `fputcsv` (no library) | BOM + UTF-8 for Excel compatibility. |
| XLSX (optional) | `phpmailer/phpmailer` + `phpoffice/phpspreadsheet` | Optional Composer packages, feature-detected. |
| Mail (optional) | `phpmailer/phpmailer` | If `MAIL_ENABLED=false` (default), reset/share flows fall back to admin-mediated handling. |
| Env/config | `vlucas/phpdotenv` (Composer) | `.env` outside document root; `.env.example` shipped without secrets. |
| Tests | `phpunit/phpunit ^9.6` | Works on PHP 8.0 (local) and 8.2/8.3. Test DB is separate from production DB. |
| Deployment | Apache (`.htaccess` + `public/` docroot) | Nginx variant documented in the Linux guide; docroot may also stay at project root with deny rules. |

**Local environment detected on this machine:** Windows, XAMPP, PHP 8.0.30 (ZTS), MariaDB 10.4.32, Composer 2.9.4, `pdo_mysql`/`mbstring`/`openssl`/`fileinfo`/`zip` present, `gd`/`intl` **absent** (no image processing dependency is required by the design; logo upload stores the original file and validates MIME server-side).

---

## 3. Runtime Architecture

```
                        ┌──────────────────────────────────────────┐
  Browser  ──HTTP(S)──▶ │ public/index.php  (single entry point)   │
                        │  ├─ SessionMiddleware (secure cookie)    │
                        │  ├─ SecurityHeadersMiddleware (CSP, etc.) │
                        │  ├─ CsrfMiddleware (POST/PUT/DELETE)      │
                        │  ├─ AuthMiddleware (session + idle TO)   │
                        │  ├─ PermissionMiddleware (route guard)    │
                        │  └─ Controller → Service → Repository → PDO│
                        └──────────────────────────────────────────┘
                                          │
                     ┌────────────────────┴────────────────────┐
                     │            MySQL / MariaDB              │
                     │  InnoDB · utf8mb4 · UTC datetimes       │
                     └──────────────────────────────────────────┘

  CLI: php bin/console <command>   →  same bootstrap (no HTTP)
```

**Request lifecycle (single front controller, no framework):**

1. `public/index.php` bootstraps `app/bootstrap.php` (autoloader, env, error handlers, session config).
2. `Router` resolves the path against `routes/web.php`, applying `{param}` constraints.
3. Middleware pipeline executes in fixed order. A failure short-circuits with a 403/419/401 or redirect.
4. The controller validates input, calls **one** service, and returns a view or a redirect. Controllers contain no SQL and no business rules.
5. The service executes domain logic inside a transaction where required, writes an audit record, and returns a DTO/array to the view layer.
6. Views are plain PHP templates rendered by `App\Support\View` with escaping helper `e()`; no logic beyond presentation.

**Why not a framework?** The brief explicitly asks for "modular MVC-inspired architecture without introducing an unnecessarily heavy framework", and shared hosting often cannot install/extend frameworks reliably. A ~350-line router + middleware + container-lite is easier for a maintainer to audit than a framework's internals, and it removes the need for Node/npm on the server.

---

## 4. Directory Layout

```
it-lab-inspection/
├── app/
│   ├── Controllers/
│   │   ├── Auth/            AuthController, InstallController, PasswordResetController
│   │   ├── Admin/           UserController, RoleController, PermissionController,
│   │   │                    BlockController, LabController, AssignmentController,
│   │   │                    ChecklistController, ScheduleController, SettingController,
│   │   │                    AuditLogController, DashboardController
│   │   ├── Inspection/      InspectionController, MyInspectionController
│   │   ├── Damage/          DamageController
│   │   ├── Report/          ReportController, ReportShareController
│   │   └── Dashboard/       ExecutiveDashboardController, ManagerDashboardController
│   ├── Models/              (Repositories, one per aggregate) — no SQL outside these + services
│   ├── Services/            AuthService, PermissionService, AssignmentService,
│   │                        ChecklistService, SchedulingService, InspectionService,
│   │                        DamageService, ReportingService, SharingService,
│   │                        AuditService, SettingService, SequenceService
│   ├── Middleware/          SessionMiddleware, SecurityHeadersMiddleware, CsrfMiddleware,
│   │                        AuthMiddleware, PermissionMiddleware, RedirectIfAuthenticated
│   ├── Support/             Router, Request, Response, View, Validator, Database,
│   │                        Session, Csrf, Config, Container, RateLimiter, Paginator
│   ├── Views/
│   │   ├── layouts/         app.blade.php (app shell), auth.blade.php, print.blade.php
│   │   ├── partials/        sidebar, topbar, flash, pagination, filters, empty-state
│   │   ├── components/      status-badge, kpi-card, data-table, confirm-form
│   │   └── pages/           mirror the controller namespaces
│   ├── Helpers/             functions.php (e(), asset(), setting(), now_utc(), to_local(), ref())
│   └── Console/             Commands (migrate, seed, admin:create, periods:generate,
│                            backup, permissions:sync, assets:publish, install:lock)
├── config/                  app.php, database.php, permissions.php, security.php, mail.php
├── database/
│   ├── migrations/          0001_…_create_core_tables.php … (numbered, forward-only)
│   ├── seeders/             RoleSeeder, PermissionSeeder, DemoSeeder, ChecklistSeeder
│   └── schema.sql           (exported snapshot of the current schema, for fresh installs)
├── public/
│   ├── index.php            front controller (only web-accessible PHP entry)
│   ├── .htaccess            rewrite + security headers + deny rules
│   ├── assets/{css,js,images,vendor}   (vendor = Bootstrap 5, Chart.js, dompdf assets)
│   └── favicon.ico
├── routes/
│   ├── web.php              route definitions (name → handler → permission → middleware)
│   └── console.php          CLI command definitions
├── storage/                 (outside docroot; chmod 750)
│   ├── logs/                app-YYYY-MM.log, security-YYYY-MM.log
│   ├── sessions/            PHP session files (private)
│   ├── cache/               compiled templates + settings cache
│   ├── reports/             generated PDF/CSV artefacts (private, served via controller)
│   ├── uploads/             attachments (private, served via controller)
│   └── backups/             mysqldump exports (private, never web-accessible)
├── bin/console              CLI entry point (php bin/console …)
├── tests/
│   ├── Unit/  Feature/  Support/  bootstrap.php
├── docs/                    (this design set + operations guides)
├── .env.example             no secrets
├── .gitignore
├── composer.json
├── phpunit.xml
└── README.md
```

**Sensitive-file rule:** `app/`, `config/`, `database/`, `storage/`, `tests/`, `vendor/`, `docs/` are *outside* `public/`. If the host forces the document root at project root, root `.htaccess` denies those directories and rewrites to `public/index.php` (documented in the shared-hosting guide). `.env` is written outside the document root and permission-checked at boot.

---

## 5. Configuration Strategy

* All runtime values come from a small built-in `App\Support\Env` loader that reads `.env` at the project root (never in `public/`). Real environment variables always win over the file.
* `config/*.php` files return plain arrays that merge env values with safe defaults; `config/permissions.php` is the **single source of truth for the permission registry** (code, role seeds and the delegation UI all read it).
* No domain names, no absolute server paths, no provider-specific values in code. Logo path is stored relative to `storage/uploads/`.
* Timezone lives in `system_settings` (key `general.timezone`, default `Asia/Karachi`) and is applied at boot; the DB connection is pinned to UTC, so all stored datetimes are UTC and all rendering converts explicitly through `to_local()`.
* Secrets required: `DB_*`, `APP_KEY` (`php bin/console key:generate`), optionally `MAIL_*`. `APP_DEBUG` (`filter_var` boolean) and `APP_ENV` switch error display — production never shows stack traces.
* **E-mail domain policy.** Only the domains in `ALLOWED_EMAIL_DOMAINS` (bootstrapped into `system_settings.general.allowed_email_domains`, default `cust.edu.pk`) may hold an account. The check runs on user creation *and* profile updates; the owner can change the list in Admin → Settings.
* **Installation path / base URL.** `Request::basePath()` derives the base path from the front controller's location, and `Request::url()` prefixes every generated link, form action, asset URL and redirect with it. The application therefore works unchanged as a sub-directory (`/inslab/public`), as an Apache document root or behind a `VirtualHost`/`Alias`. `public/.htaccess` rewrites to the front controller so pretty URLs are available wherever `mod_rewrite` is enabled; without it, `index.php/login` style URLs still work.

`.env.example` contains placeholders only:

```
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost/inslab/public
APP_KEY=
APP_TIMEZONE=Asia/Karachi
ALLOWED_EMAIL_DOMAINS=cust.edu.pk
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=it_lab_inspection
DB_USERNAME=root
DB_PASSWORD=
MAIL_ENABLED=false
```

---

## 6. Core Domain Model (summary)

| Aggregate | Root table | Behaviour |
|---|---|---|
| Identity & Access | `users`, `roles`, `permissions`, `user_roles`, `role_permissions`, `user_permissions` | RBAC + per-user allow/deny overrides; delegated administration is *data*, not code. |
| Structure | `blocks`, `labs`, `user_assignments` | University → block → lab; executives assigned to blocks and/or labs. |
| Checklists | `checklist_templates` (versioned), `checklist_item_groups`, `checklist_items` | Immutable versions; a new version = new row. Templates are retired, never edited after use. |
| Scheduling | `inspection_schedules`, `schedule_slots` (the two weekly periods), `schedule_labs`, `inspection_periods` | Concrete dated periods are generated from slots; requirements per period+lab. |
| Execution | `inspection_requirements`, `inspections`, `inspection_answers` | One transaction: requirement → inspection → answers → damage → audit. |
| Maintenance | `damage_reports`, `damage_status_history`, `damage_comments` | Independent lifecycle; resolving damage never edits inspection answers. |
| Reporting & Sharing | `report_generations`, `report_shares`, `report_share_recipients` | Same filters as the UI; authenticated or expiring-token access. |
| Governance | `audit_logs`, `system_settings`, `sequences`, `login_attempts`, `password_resets`, `notifications`, `migrations` | Traceability, configuration, counters, security telemetry. |

Full column-level detail: `docs/03-schema.md`. Relationship graph: `docs/02-erd.md`.

---

## 7. Front-End & Local Assets (no CDN dependency)

* Bootstrap 5.3 CSS/JS and Chart.js 4 are obtained **through Composer** (`twbs/bootstrap`, `chartjs/chart.js` — both ship prebuilt `dist/` files, no Node build step) and published to `public/assets/vendor/` by `php bin/console assets:publish`. A documented manual download fallback exists if Packagist is unavailable.
* `app/Helpers/functions.php::asset()` resolves an asset path with a cache-busting `?v=` query built from file mtime; `APP_ENV=production` can switch to a CDN prefix *if* the university later wants one — never required.
* Canvas graphs degrade to a hidden fallback message when Chart.js is unavailable, while the dashboard cards keep the headline figures; lab workload is a server-rendered ranked table and does not depend on Chart.js.
* CSS is a small custom theme on top of Bootstrap (CSS custom properties for brand colours), avoiding any compiled CSS toolchain.
* No inline `<script>` bodies (CSP `script-src 'self'`); all behaviour lives in `public/assets/js/app.js` + page modules using delegated events.
* Bootstrap JS bundle is vendored; modals/confirmations are used for destructive actions, plus a server-side re-confirmation for sensitive permission changes (password re-entry).

---

## 8. Service Layer — Contract Summary (stable across phases)

```php
// AuthService
attempt(string $identifier, string $password, ?string $ip): AuthResult   // rate-limited
logout(int $userId): void
issuePasswordReset(int $userId): string        // raw token, stored hashed
resetPassword(string $token, string $newPassword): bool

// PermissionService
has(User $user, string $permission): bool
can(User $user, string ...$permissions): bool            // any-of
canAll(User $user, string ...$permissions): bool
effectivePermissions(int $userId): array                  // code => allow|deny
canDelegate(User $actor, string $permission): bool       // escalation rules
grant(int $targetUserId, string $permission, int $actorId, ?string $note): void
revoke(int $targetUserId, string $permission, int $actorId, ?string $note): void
setRolePermission(int $roleId, string $permission, bool $allow, int $actorId): void
assertSystemOwnerRemains(int $userId, array $changes): void  // last-owner guard

// AssignmentService
scopeFor(int $userId): array{blocks:int[],labs:int[]}      // effective, expanded
canAccessLab(int $userId, int $labId): bool
canAccessBlock(int $userId, int $blockId): bool

// SchedulingService
generatePeriods(int $weeksAhead): int                     // idempotent
requirementsFor(int $periodId): array
refreshStatuses(int $periodId): int                       // overdue/missed, callable on read

// InspectionService
startContext(int $labId, ?int $periodId): array
submit(array $input, User $actor): array                  // transactional
correct(int $inspectionId, array $input, User $actor): array
requestReinspection(int $inspectionId, User $actor): void

// DamageService
create(array $input, User $actor): array
transition(int $damageId, string $toStatus, string $note, User $actor): array
assign(int $damageId, int $userId, User $actor): array

// ReportingService
dataset(string $reportType, array $filters, User $actor): array{columns,rows,summary,meta}
exportCsv(string $reportType, array $filters, User $actor): string
exportPdf(string $reportType, array $filters, User $actor): string   // binary path
buildReference(string $prefix, int $year): string                    // INS-2026-00001 / DMG-2026-00001

// SharingService
share(array $input, User $actor): array
revoke(int $shareId, User $actor): void
resolveAccess(string $token, User $actor): array          // authenticated or token
```

Controllers are thin wrappers over these; the services never touch `$_GET`/`$_POST` and never echo output.

---

## 9. Key Cross-Cutting Design Decisions

1. **Materialised requirements + live status refinement.** `inspection_requirements` rows are created when a period is generated (one per period × included lab). Each slot gets its own closing deadline: two days after its scheduled day, capped at Friday (a Thursday slot therefore gets Friday only). A requirement becomes `overdue` after the slot's `due_at` while its window is still open, then `missed` once `closes_at` passes; submission closes at the same boundary. Status is recomputed on read so no cron is required.

2. **Checklist versioning by row, not by mutation.** `checklist_templates` rows are versioned (`code`, `version`, `status=draft|active|retired`). Editing an *active, used* template clones it to a new version. `inspection_answers` additionally store `item_prompt_snapshot`, `item_code_snapshot`, `group_snapshot`, and the inspection stores `template_id` + `template_version` — so historical wording survives any later edit.

3. **Answers are normalised.** `response` is `ENUM('yes','no','na')` — never free text. `is_failed` is derived server-side: `response = 'no'`. `N/A` is neutral (excluded from failure counts) and only available where the item's `response_type` allows it.

4. **Reference numbers are race-safe.** A `sequences` table (`name`, `value`) is incremented with `UPDATE … SET value = LAST_INSERT_ID(value+1)` inside the same transaction as the insert, producing `INS-2026-00001` / `DMG-2026-00001` with no duplicates even under concurrency.

5. **Duplicate prevention.** `inspections` carries `submission_no` (1 = original, 2..n = authorised reinspections) with a unique key on `(period_id, lab_id, submission_no)`. Reinspections are separate rows linked by `reinspection_of_id` and never overwrite the original.

6. **Delegation is data with guard-rails.** Effective permissions = role grants ∪ direct user allows − direct user denies, with `is_system_owner` guaranteeing a floor of core permissions. Delegated admins cannot grant permissions they do not hold, cannot grant owner-only permissions, cannot modify their own grants, and cannot remove the last owner/permission-administrator. Sensitive changes require password re-entry and are always audited.

7. **Time handling.** DB session is pinned to UTC (`SET time_zone='+00:00'`); every timestamp column is `DATETIME(6)` written by the application in UTC; rendering uses `App\Support\Clock::toLocal()` with the configured university timezone. One place decides, no scattered conversions.

8. **Audit-first writes.** `AuditService::log()` is invoked inside the same transaction as the data change, so an audit row can never exist without its action and vice-versa.

9. **No cron dependency.** Period generation is idempotent and invoked (a) by CLI, (b) opportunistically on dashboard/report load when the horizon is short, and (c) on demand by an administrator. All metrics are computed from live SQL aggregates, never from cached counters that could drift.

10. **Uploads outside the docroot.** Attachments (later phase) are stored in `storage/uploads/` with random filenames, MIME-verified via `finfo`, served only through an authorised controller action. Direct web access to `storage/` is impossible when the docroot is `public/`.

---

## 10. Deployment Shapes Supported

| Shape | Docroot | Notes |
|---|---|---|
| A. Local Windows (XAMPP) | `it-lab-inspection/public` (Apache `Alias`) or `project root` with root `.htaccess` | Steps in `docs/setup-windows.md`. |
| B. Shared/free hosting | `public/` if configurable, otherwise project root + deny rules | Steps + limitations in `docs/setup-shared-hosting.md`. |
| C. University Linux server | `/var/www/itlab/public` on Apache + PHP-FPM | Steps in `docs/setup-linux-server.md` (Apache + MariaDB, TLS via certbot, cron optional). |
| D. VPS / paid hosting | Same as C, config-only change | `.env` + DNS; no code change. |

Backups: `php bin/console backup:create` (mysqldump) + `storage/backups/` outside the docroot; restore documented and verified by `backup:verify`.

---

## 11. Phase 1 Deliverables

| Artefact | Location |
|---|---|
| Architecture proposal | `docs/01-architecture.md` (this file) |
| ERD + relationships | `docs/02-erd.md` |
| Schema / table definitions | `docs/03-schema.md` |
| Role & permission matrix + delegation rules | `docs/04-permissions.md` |
| Route list & protected actions | `docs/05-routes.md` |
| Implementation phases & exit criteria | `docs/06-roadmap.md` |
| Unresolved client decisions | `docs/07-open-questions.md` |
| Project index / quick start | `README.md` |
