# Phase 1 — Implementation Plan

The work is delivered **one phase at a time**; each phase ends with a working, testable increment that does not break previously completed modules. Nothing in a later phase is allowed to rewrite an earlier phase's public contracts (routes, permission codes, column names, service method signatures) without an explicit note in the phase report.

---

## Phase 1 — Requirements, architecture, schema, routes, permissions  ✅ *(this delivery)*

**Deliverables**
1. Architecture proposal (module boundaries, runtime model, config strategy, portability) — `docs/01-architecture.md`
2. ERD + cardinality/integrity rules — `docs/02-erd.md`
3. Complete table definitions, indexes, FKs, seeds, transaction boundaries — `docs/03-schema.md`
4. Role/permission matrix + delegation guard-rails — `docs/04-permissions.md`
5. Route list with required permissions — `docs/05-routes.md`
6. Phase plan & exit criteria — this file
7. Open client decisions — `docs/07-open-questions.md`

**Exit criteria** — all seven artefacts reviewed and accepted; open questions answered or accepted with the proposed default.

---

## Phase 2 — Bootstrap, configuration, migrations, authentication, permissions

**Scope**
* `composer.json`, `.env.example`, `app/bootstrap.php`, `config/*`, PSR-4 autoloader (Composer), error/exception handling, structured logging.
* `App\Support\*` kernel: `Router`, `Request`, `Response`, `View`, `Validator`, `Database` (PDO + transaction helper), `Session`, `Csrf`, `Config`, `Clock`, `Paginator`, `RateLimiter`.
* `database/migrations/0001…` implementing the full schema of `docs/03-schema.md`; `migrate`, `migrate:status`, `db:seed` commands.
* `AuthService` + `AuthController`: login/logout, password hashing (`password_hash`, bcrypt cost 12 by default), session regeneration, idle + absolute timeout, login throttling via `login_attempts`, generic error messages, account status handling, first-run installer (`/install`) creating the initial System Administrator with the owner flag, administrator-managed password reset (mail optional).
* `PermissionService` + `PermissionMiddleware`: permission registry from `config/permissions.php`, effective-permission computation with user-level deny precedence and the owner floor, delegation rules G1–G12, `permissions.delegate` reauth flow.
* `AuditService`: append-only audit writes inside the caller transaction; security-event logging.
* Base layout, login screen, error pages, security headers + CSP.

**Exit criteria** — fresh install on a clean DB creates the schema, the first admin can log in, a second account can be created and given a delegated permission, the delegate can perform only that action, self-escalation and last-owner removal are blocked, sessions expire, brute force is throttled, and every sensitive action appears in the audit log.

---

## Phase 3 — Admin console: users, blocks, labs, assignments, checklists, delegated administration

**Scope**
* User CRUD, status management, role assignment, profile fields, password reset by admin.
* Blocks/labs CRUD with archival, `requires_inspection` flag, codes.
* Assignment management (block scope and lab scope, effective dates).
* Checklist template versioning: create, add/edit/reorder/activate/deactivate items, groups, clone-to-new-version, activate/retire templates, and the initial 6-item checklist seed.
* Delegated Administration screen: per-user allow/deny toggles, role-level permission sets, effective-permission matrix, "who holds what" view, reauth on sensitive changes, audit trail.
* Audit log viewer (read-only, filterable).

**Exit criteria** — an administrator can perform every Phase 3 operation from the UI without touching code; historic checklist wording is never rewritten; delegated permissions can be granted and revoked immediately; all changes are audited.

---

## Phase 4 — Scheduling, dynamic inspection forms, transactional submission

**Scope**
* Schedules, the two weekly slots, target labs, default executive, active dates, timezone.
* `SchedulingService`: idempotent period generation; `inspection_requirements` per period × lab; live status refinement (pending → overdue → missed) so no cron is required.
* `InspectionService`: start context, dynamic form rendering from the active template, server-side validation (mandatory answers, allowed responses), single-transaction submission, reference allocation (`INS-2026-00001`), duplicate prevention via `submission_no`, authorised reinspection (separate reference + link), replacement executive (actual submitter always recorded), correction/void workflow (original retained).
* Damage creation inside the submission transaction, damage-on-failure policy enforcement, additional damage on a "Yes" answer.

**Exit criteria** — an executive can complete a scheduled inspection end-to-end; a forced failure mid-transaction leaves no partial data; duplicate submission for the same lab/period is rejected; a reinspection produces a second, linked record; overdue/missed statuses compute correctly without a scheduler.

---

## Phase 5 — IT Executive and Manager IT dashboards

**Scope**
* Executive dashboard: assigned blocks/labs, current period, outstanding work, due/overdue, prominent *Start Inspection*, recent submissions with references and statuses, personal history, own damage.
* Manager dashboard: required/submitted/pending/overdue/missed counts, completion %, failed responses, outstanding labs, damage by severity, executive compliance, recent submissions, unresolved high-severity issues — all from live SQL aggregates.
* Inspection register: search, pagination, sorting (allow-listed columns), filters (date range, period, block, lab, executive, checklist item, status, failed-only, damage status), empty states.
* Chart.js visuals with server-rendered table fallbacks.

**Exit criteria** — every figure on both dashboards reconciles with a direct SQL count; filters and pagination behave correctly; the dashboards are usable at 360 px width.

---

## Phase 6 — Damage management and audit trail hardening

**Scope**
* Damage register, detail view with status history and comment thread, assignment, severity, lifecycle transitions with validation, closure, archival.
* Independence guarantees: resolving damage never alters inspection answers; a failed checklist item is not treated as a closed ticket.
* Audit viewer enhancements (entity timeline, export), plus audit coverage review across every module.

**Exit criteria** — every damage issue carries a unique `DMG-YYYY-NNNNN` reference and a complete transition history; inspection records are immutable under damage activity; the audit trail covers all critical actions listed in §15 of the brief.

---

## Phase 7 — Reports, PDF/CSV export, secure sharing

**Scope**
* `ReportingService` with the 8 report types, server-side validated filters, summary statistics, and a shared dataset builder used by screen, CSV and PDF.
* dompdf-based PDF output (university name, title, range, generated timestamp, prepared-by, statistics, tables, reference numbers, page numbers).
* CSV export with UTF-8 BOM; optional XLSX via PhpSpreadsheet when installed.
* Sharing: create a share, choose authorised recipients, authenticated access mode and expiring-token mode for recipients without accounts, revocation, sharing history.
* `report_generations` history.

**Exit criteria** — every report type is filterable and exportable; exports apply the same scope rules as the screens; a shared report is reachable only by an authorised recipient (or a valid unexpired token) and can be revoked instantly; unauthorised download attempts are logged.

---

## Phase 8 — Leadership dashboard, UI polish, optional notifications

**Scope**
* Director IT and Vice Chancellor read-only dashboard: completion, pending/overdue, block-wise compliance, failed-check counts, high-severity damage, trends over selectable periods, recently shared reports, links into authorised detailed reports.
* UI polish: consistent badges, confirmation dialogs, loading/success/error states, empty states, keyboard navigation, contrast review, branding (university name/logo/colour), print styles.
* Optional `notifications` table wiring: in-app alerts for overdue requirements, damage escalations and shared reports (no mail dependency).

**Exit criteria** — the leadership dashboard respects the viewer's actual permissions when loading data; a user without `damage.view_all` sees no damage descriptions; the UI passes a keyboard-only walkthrough.

---

## Phase 9 — Security testing, acceptance, deployment, documentation

**Scope**
* Automated test suite (unit + feature) per `docs/…` test matrix; CSV/XLSX/PDF outputs verified.
* Manual acceptance checklist execution with recorded results.
* Deployment guides: Windows/XAMPP, shared hosting, university Linux/Apache (+ Nginx notes), VPS migration.
* Backup/restore runbook, verified by an actual restore into a scratch database.
* Patch/upgrade policy, least-privilege DB user instructions, production-readiness checklist, known limitations.

**Exit criteria** — the full test matrix passes on a clean environment; a backup is restored and row counts verified; all three deployment guides are followed successfully by someone other than the author.

---

## Cross-phase working rules

1. **Contracts first.** Route names, permission codes, table/column names and service method signatures from Phases 1–2 are treated as the public API of the codebase. Changes require an entry in the phase report explaining the change and its migration impact.
2. **No placeholders.** Every delivered file is complete and functional. Nothing is shipped as `TODO`/`FIXME`/empty stubs.
3. **Demo data is optional and quarantined.** `DemoSeeder` is opt-in (`--allow-demo`), uses an `is_demo` marker where possible and is never used for acceptance evidence.
4. **Tests accompany behaviour.** A new service method ships with its unit/feature test in the same phase.
5. **Documentation ships with code.** Each phase updates `README.md` and the relevant `docs/` guide.
6. **Security checks per phase.** Each phase ends with a self-review against §16 of the brief (authz checks, CSRF coverage, output escaping, prepared statements, audit coverage).

---

## Risk register

| Risk | Impact | Mitigation |
|---|---|---|
| Free/shared hosting without cron | Period generation may lag | Generation is idempotent and also triggered opportunistically on dashboard/report load; CLI fallback documented. |
| Shared hosting without `.htaccess` support (nginx) | Private directories could be exposed | Document root set to `public/`; otherwise deploy a deny-rules web-server config; `bootstrap.php` aborts if `storage/` is web-accessible (probe) |
| Two checklist items with near-identical wording | Ambiguous data | Explicit open question Q1 — template version 1 ships with distinguishable wording and a `help_text` until confirmed |
| Concurrent submissions for the same lab/period | Duplicate records | `SELECT … FOR UPDATE` on the requirement + unique `(period_id, lab_id, submission_no)` |
| Clock/timezone drift between servers | Wrong overdue computation | All datetimes UTC in DB; period windows computed in the configured university timezone; single `Clock` helper |
| Legitimate delegation being abused | Privilege escalation | Guard-rails G1–G12 + mandatory reauth + full audit + owner floor |
| Local PHP 8.0 vs production 8.2+ | Syntax/feature mismatch | Code stays within PHP 8.0 syntax; no 8.1+ features; runtime check warns below 8.2 |
| Large exports timing out on shared hosting | Failed downloads | Row caps per report, streaming CSV, "regenerate" guidance, optional CLI export |
