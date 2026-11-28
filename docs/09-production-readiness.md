# Production Readiness Notes (Current Version, Pragmatic)

This document summarizes practical hardening, QA, and readiness checks for the current University IT Lab Inspection & Reporting System. **Deployment is a separate task** (Windows/XAMPP, compatible shared hosting, university Linux, migration to paid/VPS) and is not covered here.

## Security & access (pragmatic)
- **Authentication & passwords**: all operational access requires sign-in; accounts can be forced to change password (`must_change_password`). Use strong passwords and reset/disable unused accounts.
- **Authorization**: routes and actions are guarded by permissions/roles (e.g. admin, `reports.view/share/manage_shares`, inspection submit/reinspect, inspections register). Report sharing is authenticated-only, expiring, revocable, and restricted to creator/recipients (or authorized managers); no public share links. Sensitive admin actions may require recent password re-authentication; re-auth confirmation is time-windowed to avoid repeated prompts while keeping protections in place.
- **CSRF & state changes**: state-changing routes use POST with CSRF middleware where configured; keep forms using `csrf_field()`.
- **Input/output handling**: views escape output via helpers (e.g. `e()`); exports include metadata and are generated server-side. Avoid exposing debug scripts in production (`check.php`/`test_report.php` removed from this workspace).
- **IDOR/visibility**: inspection/report/share access checks enforce ownership/assignment/permissions in key flows implemented (inspections, shared report view). Continue to review any module-specific view/manage actions against least privilege as roles evolve.
- **Media/uploads**: login background serving is restricted to the active, validated image filename. Store uploads outside public reach where possible and restrict permissions.
- **Error handling**: keep detailed errors in logs (`storage/logs`) rather than exposing stack traces to end users in production; use environment-appropriate PHP error settings.

## Operational correctness (current baseline)
- **Schedules/requirements**: periods generated per schedule/timezone rules and stored consistently (UTC for operational timestamps where implemented); live status refresh covers `pending → overdue → missed` while preserving `reinspection_required` in the supported flows.
- **Submissions**: inspection submission enforces assignment/claimable/permission rules with transactional, row-locked handling and checklist/result snapshots as implemented.
- **Reporting**: reports/exports reflect current data and filters; generation history and share records persisted in reporting tables.

## QA / acceptance (pragmatic for twice-weekly use)
- Verify with a small real dataset: create blocks/labs, users/roles, assignments, active checklist, schedule, and generate periods; complete submissions (pass/fail/NA/remarks), request reinspection, and confirm statuses and register views.
- Validate reports: weekly, damage, block-wise, lab history, executive compliance, outstanding/overdue/missed, checklist failures; confirm filters and CSV export metadata/rows. Confirm PDF export if Dompdf is installed.
- Validate sharing: create expiring share with recipients, confirm creator/recipient access, non-recipient denial, expiry/revocation behavior, and view counting.
- Confirm audit logging for sensitive/admin actions where enabled and that permissions restrict access appropriately.

## Backup & restore (verify before production)
- Back up **database** (`it_lab_inspection` or configured DB) and **storage** (`storage/uploads`, `storage/logs`, etc.) on a schedule.
- Perform a **restore test** to a separate copy/environment: restore DB + storage, point config/env, confirm login, data visibility, uploads, and core workflows.

## Admin CRUD/control and data integrity
- Admin screens provide broad create/read/update/control actions for core entities (blocks, labs, users, roles, assignments, checklists/templates/groups/items, schedules/slots/lab links, etc.) with permission and CSRF protections on state changes. Checklist management supports draft structural edits and bulk item grouping; retired templates can be removed only when not referenced by schedules/inspections.
- Permanent deletions are **dependency-checked** where historical or relational integrity matters. If deletion is blocked, the UI reports why it cannot be deleted and what must be removed/handled first, and suggests safe alternatives (archive, deactivate, retire, suspend) when applicable. Permissions can be delegated in bulk with guard-rails and audit logging.
- Some records are intentionally not deletable in-app: audit log entries are immutable/read-only; system settings and permission definitions are managed/catalog records (configured, granted/revoked, or updated rather than removed as free-form records). Protected system roles/accounts/ownership and last-permission-admin safeguards are enforced.

## Documentation & guides
- In-app step-by-step guides are available: **System Guide (Admin)**, **Guide for IT Executives**, and **Guide for Higher Authorities** (see navigation/routes in the current app).
- Keep role/permission assignments, schedule configuration, and operating procedures (twice-weekly cadence, escalation for overdue/missed/damage) documented for your institution.

## Environment notes
- Developed/validated in a local XAMPP context (Windows, PHP 8.4 web runtime noted in project context). Ensure required PHP extensions, writable `storage/` paths, correct `.env`/config (DB, app URL, timezone), and HTTPS/reverse-proxy settings in the target environment during the separate deployment task.
