# Phase 1 — Open Client Decisions

Genuine ambiguities found in the brief. Each item lists the **question**, the **proposed default** implemented in the code (so development is never blocked), how to change it, and the **impact** if the answer differs.

Status legend: **OPEN** (awaiting client) · **DEFAULTED** (proceeding with the stated default, changeable in the UI) · **CONFIRMED** (agreed with the client).

---

### Q1 — "Multimedia screen is OK" vs "Multimedia equipment is OK"  ·  **OPEN** *(explicitly flagged in the brief)*

**Question.** Are these two distinct checks (e.g. *the projector/display screen* vs *the multimedia trolley/PA system and other AV equipment*), or is one a duplicate of the other?

**Default implemented.** Template *IT Lab Standard Checklist v1* ships with two separate items:
1. `MLT-04` — "Multimedia screen is OK." (group: Multimedia) — `help_text`: "Display/projector screen surface and its connection to the PC are working."
2. `MLT-05` — "Multimedia equipment is OK." (group: Multimedia) — `help_text`: "Multimedia unit components (audio, speakers, input panel, cabling) are working."

Both are answered independently; a "No" on either raises damage separately.

**How to change.** Admin → Checklists → create version 2 of the template with the final wording (history of v1 is preserved automatically). If the client confirms they are one item, v2 merges them and v1 remains intact for historic inspections.

**Impact if different.** Low — versioning exists exactly for this.

---

### Q2 — Is damage detail mandatory whenever an answer is "No"?  ·  **DEFAULTED**

**Default.** `inspection.damage_required_on_fail = 1` and per-item `requires_damage_on_no = 1`. A "No" cannot be submitted without at least one damage record linked to that answer.

**How to change.** The global switch is in Admin → Settings → Inspection; per-item overrides live in the checklist item editor. A third option — "manager approves an exception" — is implemented as: the manager can record a *damage-free failure note* against the answer instead of a damage record (requires `damage.manage`).

**Impact if different.** None — fully configurable without code changes.

---

### Q3 — Which days/times are the two weekly inspection periods?  ·  **DEFAULTED**

**Default.** Slot 1 = Monday 09:00–16:00, Slot 2 = Thursday 09:00–16:00 (weekday stored 1–7, Mon=1), labelled "Period 1 — Morning" / "Period 2 — Afternoon". Times are per-slot and editable.

**How to change.** Admin → Schedules → edit the slot's weekday, open and due time. Already-generated periods are not rewritten; changing a slot affects future periods only.

**Impact if different.** None — configuration only.

---

### Q4 — Which labs are inspected in each period?  ·  **DEFAULTED**

**Default.** Every active lab with `requires_inspection = 1` is included in both periods; `schedule_labs` allows per-schedule inclusion/exclusion and a default responsible executive.

**How to change.** Admin → Schedules → target labs.

**Impact if different.** None.

---

### Q5 — Who may request a reinspection, and does a pending reinspection block period completion?  ·  **DEFAULTED**

**Default.** Only users with `inspections.reinspect` (Manager IT by default) may request one, with a mandatory reason. A request is only offered or accepted while the original slot's catch-up window is still open; once that window closes, the executive could not submit the follow-up, so the requirement stays closed. The requirement's status becomes `reinspection_required` and it counts as **not complete** in the completion percentage until the reinspection is submitted. The original inspection remains visible and marked `superseded` once a reinspection exists.

**How to change.** Permission-driven (delegatable); the "counts as incomplete" rule is a single setting in the Reporting service (documented as `inspection.reinspection_blocks_completion`).

---

### Q6 — Damage severity criteria and resolution SLA  ·  **DEFAULTED**

**Default.** Severity is chosen manually by the reporter from Low / Medium / High / Critical. No automatic SLA is applied; `target_resolve_at` is optional and can be set when the issue is assigned.

**Open sub-question for the client.** Are there agreed definitions per severity (e.g. "High = CCTV offline in a block with no alternative camera") and target resolution times? These would become a lookup table in `system_settings` + a future `damage_severity_policies` table.

**Impact if different.** Low — the enum can be extended with a migration; no data loss.

---

### Q7 — Reference-number format  ·  **DEFAULTED**

**Default.** `INS-YYYY-NNNNN` (e.g. `INS-2026-00001`) for inspections, `DMG-YYYY-NNNNN` for damage, `RPT-YYYY-NNNNN` for report shares. The year is the year of the inspection date (in university time), and the counter resets per year.

**How to change.** Prefix and padding live in `config/app.php` (`reference_formats`). Changing the prefix affects new records only; historic references remain as-is.

---

### Q8 — Do executives keep visibility of labs they are no longer assigned to?  ·  **DEFAULTED**

**Default.** Visibility is based on the *current* assignment for operational data, but an executive always retains read access to the inspections **they personally submitted** and to damage linked to those inspections (via `inspections.view_own` / `damage.view_own`). Assignments are effective-dated, so historic attribution is preserved.

**How to change.** A setting `inspection.retain_previous_assignee_access` can extend visibility to the whole historic scope.

---

### Q9 — "N/A" responses  ·  **DEFAULTED**

**Default.** The initial checklist is Yes/No only (`response_type = 'yes_no'`). `yes_no_na` is available per item for future versions. An "N/A" answer is neutral: it does not count as a failure and reduces the failure denominator accordingly. The requirement says "Every active checklist item must support a Yes/No response" — that is satisfied by the initial version.

---

### Q10 — Does an executive get a grace period to edit their own submission?  ·  **DEFAULTED**

**Default.** No. A submitted inspection is immutable for the executive. Corrections are made by a Manager (permission `inspections.correct`) as a **new linked record** that keeps the original intact. Rationale: the brief requires "cannot alter submitted inspection answers" and an auditable correction workflow.

---

### Q11 — Which reports are shared with the Director/VC by default?  ·  **OPEN**

**Question.** Should the leadership dashboard auto-list all university-wide data (subject to permission), or only reports explicitly shared by a Manager?

**Default implemented.** The Director/VC role has `inspections.view_all`, `damage.view_all`, `reports.view`, `reports.view_shared` and `reports.delete_own`. They open shared reports through the explicit "Recently shared reports" channel; `reports.generate`, `reports.export` and `reports.share` are not granted by default but remain grantable by a System Administrator.

**Impact if different.** Low — the leadership dashboard can be switched to a "shared-only" data source by changing one setting.

---

### Q12 — Audit-log retention and privacy  ·  **DEFAULTED**

**Default.** Audit logs are retained indefinitely (no purge permission exposed in v1). Passwords, session identifiers, tokens and raw SQL are never written to audit entries — only action, entity, actor, timestamp and a change summary.

---

### Q13 — Single sign-on / university e-mail verification  ·  **DEFERRED (explicitly optional)**

**Default.** Local accounts only, created by an administrator, with `email_verified_at`, `external_id` and `auth_provider` columns reserved for a later SSO integration. No public registration.

---

### Q14 — Bilingual (English/Urdu) interface?  ·  **OPEN**

**Question.** Is an Urdu or bilingual interface required? Nothing in the brief mentions localisation.

**Default.** English only, with the `language` column on `users` and `general.default_locale` in settings ready for a later i18n layer.

---

### Q15 — Who are the initial system owners?  ·  **DEFAULTED (operational)**

**Question.** The brief says "The System Administrator is the initial highest-privilege account" but does not name the person(s). The installer creates one owner; the owner can designate further owners via `system.owner.manage`.

**Default implemented locally.** The initial owner is `muhammad.awais@cust.edu.pk`, created with `php bin/console admin:create` on the development machine. The installer sets `must_change_password = 1`, so the very first sign-in forces a password change.

**Needed from the client before go-live.** The official e-mail address(es) of every initial owner, and the person who will perform the first installation. No credentials are ever embedded in code — the owner types them into the installer, or uses `php bin/console admin:create` on the server. Additional owners are designated in Admin → Users (G12).

**Impact if different.** None — creating, renaming and transferring ownership are all runtime operations; no migration is required.

---

### Q16 — Production hosting target for official records  ·  **OPEN (operational)**

**Question.** The brief warns that free hosting "is not reliable enough for official university records" but does not fix the production target.

**Default.** The system is developed and tested on shared/free hosting, then deployed to a university-owned Linux server (Apache + PHP + MariaDB/MySQL) with HTTPS, off-site backups and a documented retention policy. The deployment guides for all three targets are written in Phase 9 so the decision can be taken late without code changes.

---

### Q17 — Which e-mail domains may hold accounts?  ·  **DEFAULTED**

**Question.** The brief says the system is for the university but does not name the domain policy.

**Default implemented.** Only `@cust.edu.pk` accounts may be created (`ALLOWED_EMAIL_DOMAINS` in `.env`, mirrored into `system_settings.general.allowed_email_domains`). The domain check is enforced on user creation **and** on profile updates; the list is editable by the owner in Admin → Settings without touching the environment file.

**How to change.** Admin → Settings → General → "Allowed e-mail domains" (comma separated). The `.env` value is only the bootstrap default.

**Impact if different.** None.

---

### Q18 — Installation path / application URL  ·  **DEFAULTED**

**Question.** The application may be installed as a sub-directory (`/inslab/public`), as a document root, or behind an Apache `Alias`/virtual host.

**Default implemented.** The base path is derived from the request (`SCRIPT_NAME` / `REQUEST_URI`), so every generated URL — links, form actions, assets, redirects — carries the correct prefix automatically. Both `…/public/index.php/login` (no mod_rewrite needed) and `…/public/login` (mod_rewrite enabled) work.

**How to change.** For a document-root install, point Apache/XAMPP at the `public/` folder and set `APP_URL` in `.env` accordingly. `public/.htaccess` already rewrites to the front controller (`RewriteBase /inslab/public/` on the development machine — update that line when the installation path changes).

**Impact if different.** None — no code change is required.
