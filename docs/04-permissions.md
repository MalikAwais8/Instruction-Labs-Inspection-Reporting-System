# Phase 1 — Role & Permission Matrix (incl. Delegated Administration)

## 1. Model

Authorisation is **database-driven RBAC + per-user overrides**, evaluated server-side on every request.

```
EffectivePermissions(user) =
    ( ⋃ over user's roles of role_permissions where effect='allow' )
  − ( ⋃ over user's roles of role_permissions where effect='deny' )
  ∪ ( user_permissions where effect='allow' and (expires_at is null or expires_at > now) )
  − ( user_permissions where effect='deny' )
  ∪ ( owner floor, if user.is_system_owner = 1 )
```

* **User-level `deny` always wins** over every role grant — this is the reliable way to remove a capability temporarily without touching the role.
* **Owner floor:** a user with `is_system_owner = 1` always retains `system.config`, `permissions.delegate`, `system.owner.manage`, `users.manage`, `roles.manage`, `audit.view` — even if those grants are accidentally removed from their roles. Removal is *reported* in the audit log as an anomaly, not silently honoured.
* **Scope (assignment) is orthogonal to permission.** Holding `inspections.view_all` does not bypass lab scoping for executives; scope is enforced by `AssignmentService` inside the service layer, and the two checks are combined: *permission AND scope*.
* Roles are **containers**, not authorities: adding `manager_it` to a user grants exactly what `role_permissions` says for that role — nothing more.

Evaluation result is cached per request (keyed by user id + a permission-version counter bumped on any change) to avoid repeated queries; the cache is invalidated whenever any role/permission/assignment row changes.

---

## 2. Permission Catalogue

`config/permissions.php` is the single source of truth. The UI renders from it; `PermissionService` validates against it; the seeder syncs `permissions` rows from it.

### 2.1 Structure

| Code | Label | Group | Delegable | Owner-only |
|---|---|---|---|---|
| `blocks.view` | View blocks | structure | ✔ | – |
| `blocks.manage` | Create/edit/archive blocks | structure | ✔ | – |
| `labs.view` | View labs | structure | ✔ | – |
| `labs.manage` | Create/edit/archive labs | structure | ✔ | – |
| `assignments.view` | View executive assignments | structure | ✔ | – |
| `assignments.manage` | Assign executives to blocks/labs | structure | ✔ | – |
| `assignments.split` | Split a large quick lab between executives | structure | ✔ | – |
| `checklists.view` | View checklist templates | checklist | ✔ | – |
| `checklists.manage` | Create/version/activate checklist templates and items | checklist | ✔ | – |
| `schedules.view` | View inspection schedules | schedule | ✔ | – |
| `schedules.manage` | Configure inspection days, periods, due dates, targets | schedule | ✔ | – |
| `schedules.generate` | Generate periods and requirements from a saved window | schedule | ✔ | – |
| `inspection_periods.view` | View generated inspection periods and their counts | schedule | ✔ | – |
| `inspection_periods.manage` | Delete generated inspection periods when history allows | schedule | ✔ | – |
| `inspections.view_own` | View own inspections | inspections | ✔ | – |
| `inspections.view_all` | View all inspections (scoped by permission) | inspections | ✔ | – |
| `inspections.submit` | Start and submit inspections | inspections | ✔ | – |
| `inspections.correct` | Approve/record corrections to submitted inspections | inspections | ✔ | – |
| `inspections.reinspect` | Request authorised reinspection | inspections | ✔ | – |
| `damage.view_own` | View damage raised in own inspections | damage | ✔ | – |
| `damage.report` | Create a damage or maintenance report | damage | ✔ | – |
| `damage.view_all` | View all damage issues | damage | ✔ | – |
| `damage.manage` | Update status, assign, resolve, close damage | damage | ✔ | – |
| `damage.assign` | Assign damage to a person | damage | ✔ | – |
| `reports.view` | Open the report centre and available report history | reports | ✔ | – |
| `reports.view_shared` | Open reports shared with the signed-in user | reports | ✔ | – |
| `reports.generate` | Generate report previews/screens | reports | ✔ | – |
| `reports.export` | Export reports as CSV/PDF | reports | ✔ | – |
| `reports.share` | Create a source-backed share for recipients | reports | ✔ | – |
| `reports.manage_shares` | Review/revoke shares created by any user | reports | ✔ | – |
| `reports.delete_own` | Soft-delete own generated reports and shares | reports | ✔ | – |
| `reports.delete_any` | Soft-delete any generated report or share | reports | ✔ | – |
| `audit.view` | View the audit trail | governance | ✔ | – |
| `users.view` | View user accounts | administration | ✔ | – |
| `users.manage` | Create/edit/suspend/deactivate users | administration | ✔ | – |
| `roles.view` | View roles and their permission sets | administration | ✔ | – |
| `roles.manage` | Create roles and edit role permission sets | administration | ✔ | – |
| `permissions.delegate` | Grant/revoke delegated permissions | administration | ✔ | ✔ (only the owner may confer it) |
| `system.config` | Edit system settings | administration | ✔ | – |
| `system.owner.manage` | Manage system-owner designation | administration | ✖ | ✔ |
| `system.force_delete` | Use administrator force delete on dependent records | administration | ✔ | – |
| `audit.purge` | Delete audit entries (v2, not exposed in v1 UI) | governance | ✖ | ✔ |

### 2.2 System-level vs operational split

* **Operational permissions** (`structure`, `checklist`, `schedule`, `inspections`, `damage`, `reports`) may be delegated freely by an authorised delegate.
* **System-level permissions** (`administration`, `governance`) carry the guard-rails in §5: a delegate may only grant what they already hold, may never grant `permissions.delegate`, `system.owner.manage` or `audit.purge`, and may never modify their own grants.

---

## 3. Role → Permission Matrix (out-of-the-box)

Legend: **✔** granted by default · **◐** conditional · **✖** not granted · **(opt)** only when explicitly delegated.

| Permission | IT Executive | Manager IT | Director IT | Vice Chancellor | System Administrator |
|---|:--:|:--:|:--:|:--:|:--:|
| `blocks.view` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `blocks.manage` | ✖ | ✖ | ✖ | ✖ | ✔ |
| `labs.view` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `labs.manage` | ✖ | ✖ | ✖ | ✖ | ✔ |
| `assignments.view` | ✔ (own) | ✔ | ✔ | ✔ | ✔ |
| `assignments.manage` | ✖ | (opt) | ✖ | ✖ | ✔ |
| `assignments.split` | ✖ | (opt) | ✖ | ✖ | ✔ |
| `checklists.view` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `checklists.manage` | ✖ | (opt) | ✖ | ✖ | ✔ |
| `schedules.view` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `schedules.manage` | ✖ | (opt) | ✖ | ✖ | ✔ |
| `inspections.view_own` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `inspections.view_all` | ✖ | ✔ | ✔ | ✔ | ✔ |
| `inspections.submit` | ✔ | (opt) | ✖ | ✖ | ✔ |
| `inspections.correct` | ✖ | ✔ | ✖ | ✖ | ✔ |
| `inspections.reinspect` | ✖ | ✔ | ✖ | ✖ | ✔ |
| `damage.view_own` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `damage.report` | ✔ | ✖ | ✖ | ✖ | ✔ |
| `damage.view_all` | ✖ | ✔ | ✔ | ✔ | ✔ |
| `damage.manage` | ✖ | ✔ | ✖ | ✖ | ✔ |
| `damage.assign` | ✖ | ✔ | ✖ | ✖ | ✔ |
| `reports.view` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `reports.view_shared` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `reports.generate` | ✖ | ✔ | ✖ (opt) | ✖ (opt) | ✔ |
| `reports.export` | ✖ | ✔ | ✖ (opt) | ✖ (opt) | ✔ |
| `reports.share` | ✖ | ✔ | ✖ (opt) | ✖ (opt) | ✔ |
| `reports.manage_shares` | ✖ | ✔ | ✖ | ✖ | ✔ |
| `reports.delete_own` | ✔ | ✔ | ✔ | ✔ | ✔ |
| `reports.delete_any` | ✖ | ✖ | ✖ | ✖ | ✔ |
| `audit.view` | ✖ | (opt) | (opt) | (opt) | ✔ |
| `users.view` | ✖ | (opt, executives only) | (opt) | (opt) | ✔ |
| `users.manage` | ✖ | (opt, executives only) | ✖ | ✖ | ✔ |
| `roles.view` | ✖ | (opt) | (opt) | (opt) | ✔ |
| `roles.manage` | ✖ | (opt) | ✖ | ✖ | ✔ |
| `permissions.delegate` | ✖ | (opt) | (opt) | (opt) | ✔ (owner only source) |
| `system.config` | ✖ | (opt) | ✖ | ✖ | ✔ |
| `system.owner.manage` | ✖ | ✖ | ✖ | ✖ | ✔ |
| `audit.purge` | ✖ | ✖ | ✖ | ✖ | ✔ |

**Notes**

* Manager IT **does not** receive `users.manage`, `roles.manage`, `permissions.delegate` or `system.config` by virtue of the job title — the brief explicitly forbids automatic administrative powers.
* General account lists and inspector/executive filters use one role-aware visibility matrix: System Administrator sees everyone except themselves; the Vice Chancellor sees everyone except the administrator and themselves; Director IT sees everyone except the administrator, the Vice Chancellor and themselves; Manager IT sees everyone except the administrator, Director IT, Vice Chancellor and themselves; an IT Executive is limited to themselves. Director IT and Vice Chancellor are separate built-in roles. This applies to the inspection register, main inspections filter, user register, assignments, permission accounts and schedule labels.
* If `users.view` / `users.manage` are delegated to a Manager IT account, account creation still assigns only the IT Executive role, and account management remains limited by `UserManagementPolicy`. Archiving, deleting and force-deleting accounts remain System Administrator actions regardless of delegated permissions.
* Director IT and Vice Chancellor are read-only for operational data: no `inspections.submit`, `inspections.correct`, `damage.manage`, or any administration permission by default. They open shared reports with `reports.view_shared`; `reports.generate`, `reports.export` and `reports.share` remain grantable options but are not defaults.
* Director IT and Vice Chancellor use a dedicated leadership landing page: overview charts across every active block and every registered active lab, plus active reports shared by Manager IT with direct PDF download. Their navigation is limited to Dashboard, Reports and Profile; Damage Reports and My Inspections are not offered even when view permissions exist. Their profile shows only the assigned role name — `Director IT` or `Vice Chancellor` — with no level badge.
* Share recipients are chosen through a role-scoped type-ahead, never an open user list. The same `ReportRecipientService` scope filters the search response and validates every share POST:
  * IT Executive → IT Executives and Manager IT.
  * Manager IT → IT Executives, Director IT and Vice Chancellor.
  * Director IT and Vice Chancellor → Manager IT, Director IT and other Vice Chancellors; each role is a separate built-in role.
  * System Administrator → all non-administrator roles.
  * Nobody is offered the System Administrator, a system owner, an inactive/deleted user, or themselves.
* Report generation is data-scoped as well as permission-gated. If `reports.generate` / `reports.export` / `reports.share` are delegated to an IT Executive, their screens, exports and share snapshots are forced to their own inspections, damage reports and assignments; a crafted `exec_id` cannot widen the scope. Manager IT and System Administrator retain university-wide report data; Director IT and Vice Chancellor use reports shared with them.
* For a self-scoped IT Executive, the share form's block and lab selects show only active assignments: a block assignment includes its labs, and a lab assignment exposes its parent block. Posted ids outside that set are cleared before they reach a query or share snapshot; the executive select still contains only the signed-in account.
* Secure shares may be time-limited or permanent. Choosing **Never** stores a null expiry; revocation and deletion of the source generated report still remove recipient access immediately.
* An IT Executive keeps the personal dashboard even when `reports.view` is present for their own report area: no university-wide totals, block summaries, or system-wide damage counts. Broader roles with `inspections.view_all` or `system.config` retain the organisation-wide view.
* The dashboard shows attention badges only where a count is non-zero (overdue, claimable, missed, unassigned or high/critical damage); it no longer renders a separate "Needs attention" or "My account" card. Recent inspections are capped at four rows, and open damage by severity is presented on `/damage` only when open records exist.
* Report date ranges are private to the signed-in user and report type. They are stored in the session, displayed as `dd/mm/yyyy` with a calendar picker, and exports use those saved values; no report filter values are carried in URLs or generation links.
* The dashboard overdue and missed badges use session-bound outstanding-report presets that show only the selected status. Requirements by block are drawn as a grouped analytics chart, and the action queue card is hidden when the signed-in user has no actionable work. Dashboard charts treat overdue as a highlighted subset of open work, so the status and block counts stay aligned. Leadership charts use the same Open definition but cover all active blocks, including zero-count areas.
* Lab workload replaces the crowded column chart with a ranked table covering every registered active lab, busiest first. Each row shows exact Open, Overdue and Missed counts plus a 100% workload mix bar: blue on-track open, amber overdue and red missed. The key beneath it prints the combined Open share first, then the on-track / overdue / missed percentages. Open includes overdue, so the bar splits it before adding missed work once; the three segments always total 100%. The table scrolls with a sticky header so long lab lists stay readable. Manager IT and the System Administrator see it alongside Director IT and Vice Chancellor. Each graph's setting also accepts an explicit user allowlist, which can narrow or extend that built-in audience for an individual account.
* The current-week overview is one combined bar chart of this week's Open / Overdue / Missed requirements (by due date) and Pass / Fail submissions (by submission date). It uses the Monday–Friday university working week, ending with Friday's close, respects the signed-in user's normal dashboard scope (or the estate-wide scope on leadership dashboards), and shows zeros when the week is quiet.
* System Administrators control every dashboard graph in **Settings → Dashboard graphs**: Enable/Disable radios, and either **All eligible users** (built-in role audience) or **Selected users** (explicit allowlist). Disabling a graph hides it from everyone; every change is audited.
* Operational guidance (sharing, scheduling, checklist lifecycle, permissions, settings, deletion safety, and so on) lives on the `/guidelines` page, not inline on working screens. System Administrators can always open it; other roles see it only when an administrator enables `guides.allow_guidelines` in **Settings → Guides & walkthrough access** (default off). The role-specific guide pages remain linked from there and still use the separate `guides.allow_user_guides` switch.
* An executive additionally needs an **active assignment** to the lab to submit or view its inspections; permission alone is not sufficient.
* A user may hold several roles (e.g. Manager IT + IT Executive); effective permissions are the union with denies applied last.

---

## 4. Delegated Administration — What the Administrator Can Configure

The Admin → **Delegated Administration** screen exposes one control per capability in §2.1 with three states per target:

| State | Meaning | Storage |
|---|---|---|
| **Inherited** | Permission comes from the target's role(s) | no row in `user_permissions` |
| **Explicitly allowed** | Extra permission for this user only | `user_permissions(effect='allow')` |
| **Explicitly denied** | Blocks the permission even if a role grants it | `user_permissions(effect='deny')` |

Two delegation surfaces:

1. **Per-user delegation** — grant/revoke on a single account (the most common case).
2. **Role-set delegation** — add/remove a permission on a role (affects every holder of that role). UI warns with the affected-user count and requires confirmation.

Both write to `audit_logs` with `action = permission.granted | permission.revoked | role_permission.granted | role_permission.revoked`, `entity_type = user|role`, `changes` JSON = `{permission, from, to, scope}`.

### 4.1 The delegation screen's capability toggles (mapped to the brief)

| Brief requirement | Implementation |
|---|---|
| Enable/disable **user-management access** | `users.view` + `users.manage` (and `roles.view` for role assignment) |
| Enable/disable **role and permission management** | `roles.view`, `roles.manage`, `permissions.delegate` |
| Enable/disable **block and lab management** | `blocks.manage`, `labs.manage` (viewing stays with `*.view`) |
| Enable/disable **executive assignment management** | `assignments.manage` |
| Enable/disable **splitting a large lab between executives** | `assignments.split` (administrator-level; delegate explicitly) |
| Enable/disable **checklist and template management** | `checklists.manage` |
| Enable/disable **inspection schedule management** | `schedules.manage` |
| Enable/disable **requirement generation only** | `schedules.generate` |
| Enable/disable **viewing generated inspection periods** | `inspection_periods.view` |
| Enable/disable **deleting generated inspection periods** | `inspection_periods.manage` |
| Enable/disable **administrator force delete** | `system.force_delete` |
| Enable/disable **report configuration and report sharing** | `reports.generate`, `reports.export`, `reports.share`, `reports.manage_shares` |
| Enable/disable **damage-management permissions** | `damage.manage`, `damage.assign` |
| Enable/disable **audit-log viewing** | `audit.view` |
| Enable/disable **system configuration access** | `system.config` |
| Review **effective permissions** per user | "Effective permissions" matrix on the user profile (union of role grants + overrides, with source shown) |
| See **who granted/changed/revoked and when** | Audit viewer filtered by `permission.*` actions, showing actor + timestamp |

---

## 5. Delegation Guard-Rails (hard rules, enforced server-side)

| # | Rule | Enforcement point |
|---|---|---|
| G1 | Only the initial System Administrator or an explicitly authorised permission administrator (`permissions.delegate`) may grant/revoke permissions. | `PermissionService::grant()` → `assertActorMayDelegate()` |
| G2 | A delegate may only grant permissions they **themselves hold** (no privilege amplification). | `canDelegate(actor, permission)` = `actor is owner` **or** (`actor.has(permission.delegate)` **and** `actor.has(permission)` **and** `!permission.isOwnerOnly`) |
| G3 | Owner-only permissions (`permissions.delegate`, `system.owner.manage`, `audit.purge`) can only be granted by the **system owner**. | `permissions.requires_owner` flag |
| G4 | A delegate may **never** modify their own permission grants, nor the grants of the system owner, nor of a user who holds `permissions.delegate` unless the actor is the owner. | `assertNotSelfEscalation()` / `assertNotAboveActor()` |
| G5 | The **last active system owner** may not be demoted, suspended, deactivated or stripped of essential permissions. | `assertSystemOwnerRemains()` — counts active owners before/after the change |
| G6 | The **last active user holding `permissions.delegate`** may not have it revoked. | `assertDelegateRemains()` |
| G7 | Sensitive changes require **reauthentication** (current password) plus an explicit confirmation phrase. | `ReauthMiddleware` on: role/permission changes, owner designation, account creation, password reset by admin, settings changes, report sharing bulk actions |
| G8 | Every grant, revoke, role change and account-status change is written to the audit log inside the same transaction. | `AuditService::log()` |
| G9 | Delegated privileges can be revoked **immediately** (single click, no delay); the affected user loses access on their next request. | `user_permissions.revoked_at` set, permission-version bump invalidates cache |
| G10 | A **client-side role selector is never authoritative.** Role IDs posted by the client are re-validated against the actor's delegable set; anything not permitted is rejected with 403 and audited. | `PermissionService::assertRoleAssignable(actor, roleId)` |
| G11 | The system owner retains technical control: deployment, `.env`, migrations and backups remain the owner's responsibility; the app lets the owner delegate *operational* administration without surrendering the system. | Owner floor (§1) + owner-only permissions |
| G12 | A non-owner delegate can never become owner; only the owner can set/clear `is_system_owner`. | `system.owner.manage` is owner-only (G3) |

---

## 6. Enforcement Points (authorisation is never UI-only)

| Layer | Mechanism | Example |
|---|---|---|
| Route | `PermissionMiddleware` reads the route's `permission` option and calls `PermissionService::has()`; 403 on failure. | `POST /admin/users` requires `users.manage` |
| Service | Every service method begins with an explicit `assert*` call; services are the only place business data is read/written. | `InspectionService::submit()` → `assertCanInspectLab($actor, $labId)` (permission **and** assignment scope) |
| Query | Repository "scoped" methods take the actor's scope as a mandatory argument, so an un-scoped read is not expressible. | `InspectionRepository::forUser($actor, $filters)` |
| Export | `ReportingService` re-checks `reports.export` + the same scope rules as the on-screen data; exports never widen visibility. | Executive cannot export other executives' records |
| Download | Report/share downloads require the share record, an authenticated recipient (or a valid unexpired token), and `can_download`. | `GET /reports/shared/{token}/download` |
| View | Views only render what the controller passed; the sidebar/nav is built from the effective permission set (convenience only). | Hidden buttons + server checks |

**IDOR protection:** every record route resolves the record *with* the actor's scope in the same query (e.g. `LabRepository::findScopedForUser($id, $actor)`); a record outside scope returns **404**, not 403, so existence is not disclosed.

---

## 7. Effective-Permission Reporting

The Admin → Users → "Effective permissions" view shows, per user:

* the set of permission codes with an explicit **source** (`role: manager_it`, `direct grant (by X, on date)`, `direct deny`, `owner floor`);
* inherited vs overridden state;
* a warning banner if the user's permission set was changed since their last login (helps identify stale delegations);
* an export (CSV) of the full matrix for audit purposes.

The Delegated Administration screen also lists, per permission, **which users currently hold it and by which route** — this is the "review the effective permissions assigned to each user" requirement.

---

## 8. Default Delegation Scenarios (documented presets, not auto-applied)

The installer offers *suggested* presets the owner may apply with one click (each is an explicit, audited write):

| Preset | Effect |
|---|---|
| "Manager IT — operational only" | Grants `assignments.manage`, `checklists.manage`, `schedules.manage` to `manager_it`. No admin permissions. |
| "Manager IT — full operations" | Previous + `audit.view`. |
| "Deputy for user management" | Creates a user with `users.view`, `users.manage`, `roles.view` but **not** `roles.manage`/`permissions.delegate`. |
| "Departmental auditor" | A Director/VC with `audit.view` only. |
| "Read-only leadership" | Director IT with `inspections.view_all`, `damage.view_all`, `reports.view`, `reports.view_shared`, `reports.delete_own` — already the default. `reports.generate/export/share` remain grantable options. |

Presets never include owner-only permissions and never remove the owner's own access.

---

## 9. Worked examples (expected behaviour, used as acceptance criteria)

| Scenario | Expected result |
|---|---|
| Manager IT (no delegation) opens `/admin/users` | 403 page "You do not have permission to access this area"; the nav item is hidden but the URL is still blocked. |
| Owner delegates `users.manage` to Manager IT | Manager IT can now open the user list, create accounts; every action appears in the audit log with actor = Manager IT. |
| Manager IT tries to grant `roles.manage` to themselves | Rejected: "A delegate cannot grant a permission they do not hold" (G2) and cannot modify own grants (G4). Audit records the *attempt* as `security` severity. |
| Manager IT tries to grant `permissions.delegate` to anyone | Rejected: owner-only permission (G3). |
| Owner revokes `users.manage` from Manager IT | Effective immediately; Manager IT's next request is blocked (G9). |
| Owner attempts to remove `permissions.delegate` from the only holder | Rejected: "At least one active permission administrator must remain" (G6). |
| Owner attempts to deactivate the last active system owner | Rejected: "The last active system owner cannot be deactivated" (G5). |
| Executive assigned to Block A opens a lab in Block B | 404 (record outside scope) for direct URL access; hidden from lists. |
| Executive holds `inspections.view_all` by delegation but no assignment | Can view university-wide register (scoped by permission) but still cannot *submit* for unassigned labs (scope check in `InspectionService`). |
| Director IT calls the PDF export endpoint directly | Allowed only for report types covered by their permissions; damage descriptions included only if `damage.view_all`; otherwise redacted. |
| Any user calls the audit-log delete endpoint | No such route exists; `audit.purge` is owner-only and unimplemented in v1 UI. |
