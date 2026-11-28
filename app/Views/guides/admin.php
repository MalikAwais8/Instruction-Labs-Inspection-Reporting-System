<?php /** @var string $title */ ?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h2 class="h5 mb-0"><?= e($title) ?></h2>
  <span class="text-muted small">Current version: <?= e(\App\Services\SettingService::appVersion()) ?></span>
</div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">1. Sign in and first-time access</h3>
  <ol class="mb-0">
    <li>Open the system URL (e.g. <code>http://localhost/inslab/</code>) and sign in with your university email and password.</li>
    <li>If your account requires a password change, you will be prompted to set a new password before continuing.</li>
    <li>Use <strong>My profile</strong> to review/update your details and change your password when needed.</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">2. Initial setup (structure & people)</h3>
  <ol class="mb-0">
    <li><strong>Blocks & Labs</strong> (Administration/Structure): create blocks, then create labs under blocks (codes/names/active status). You can archive/restore, activate/deactivate, and permanently delete records where dependency checks allow. If deletion is blocked, the system explains why and what must be removed/handled first (or recommends a safe alternative such as archiving). As a system administrator you also get <strong>Force delete</strong> per block/lab (including archived records): it removes the selected record together with its labs (for a block) and dependent schedule links, requirements, inspections/answers, and linked damage reports in one transaction. Force delete is destructive and audited — prefer archive/normal delete when history must be preserved.</li>
    <li><strong>Users & Roles</strong>: create and edit user accounts, assign roles, and review effective permissions. Admins can suspend/inactivate, archive, or permanently delete accounts only when safety/history constraints allow (self/owner/last-permission-admin are protected) with clear explanations. System administrators also get <strong>Force delete</strong> on a user's detail page: it removes the account together with history that references it (their inspections/answers, damage reports/history/comments they authored, and report artifacts/shares they created) in one transaction — destructive and audited; self, system-owner, and last-permission-admin safeguards still apply. Roles can be created/edited and deleted when not system-protected and not assigned to users; administrators can force delete a custom role, which detaches it from all assigned users (system roles remain protected). Permissions can be granted/revoked individually or in bulk; sensitive permission actions may require password confirmation once within the re-authentication window (you may be asked to resubmit the action after confirming).</li>
    <li><strong>Assignments</strong>: assign a user to one or more labs (or optionally to a whole block, which covers all of its labs) with valid date ranges. This is the single source of responsibility: schedule target labs inherit the executive from here. Assignments can be edited, deactivated, or permanently deleted (deactivation is available as a safer alternative when you want to retain history). Unassigned labs may still be actionable by submitters depending on permissions/workflow.</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">3. Checklists, schedules, and inspection periods</h3>
  <ol class="mb-0">
    <li><strong>Checklists</strong>: create/manage template versions, groups, and items. Draft templates allow full structural editing (groups/items/order) including bulk grouping of selected items. Template name/description can be updated when needed. Retired templates can be permanently deleted when not active and not referenced by schedules/inspections; active or historically referenced templates are protected for integrity (clone to a new draft version for structural changes). System administrators get <strong>Force delete</strong> on the template page: it removes the template, its groups/items, and every schedule, period, requirement, inspection/answer and linked damage report that uses it in one transaction. Administrators can also force delete items and groups on non-draft templates (item force delete removes inspection answers that reference it; group force delete leaves its items ungrouped). Force delete is destructive and audited — prefer cloning/retiring when history must be preserved. Activate the checklist version to be used for inspections (keep items clear and practical for twice-weekly checks).</li>
    <li><strong>Schedules</strong>: create, edit, and manage schedules. Pick the generation window at creation (1, 2, 3 weeks, or about a month); the manage page’s Generate button always uses that window, counted from the schedule’s Active from week. Define <em>slots</em> (recurring weekly inspection windows), attach/remove target labs (executives are inherited from Assignments), and generate inspection periods/requirements.
      <ul>
        <li><strong>Slots:</strong> choose the weekday by name and set <strong>Opens</strong>/<strong>Due</strong> times in 24-hour <code>HH:MM</code> format (e.g. 07:30–21:00, the university operating hours). For twice-weekly checks, add two slots (e.g. Monday and Thursday).</li>
        <li><strong>Generation:</strong> click “Generate Periods &amp; Requirements”. It follows the schedule’s saved generation window (1–4 weeks) from the Active from week — for example, 2 slots × 2 labs × 4 weeks create 16 requirements. Change the window in the schedule edit form when needed. The same run does not duplicate existing items, and it reconciles stale windows after a slot weekday/time change: empty obsolete periods are removed, while periods with submitted inspections are archived (hidden from active registers but kept as history). Windows that have already closed are skipped and reported. Executives can only start an inspection while its window is open; future items cannot be submitted early. The dashboard/<em>My Inspections</em> shows actionable ones (pending/overdue/reinspection-required), so the visible count may differ (e.g. 3) depending on status, assignment, timing, and saved range.</li>
        <li><strong>Lifecycle:</strong> normal schedule/slot deletion stays dependency-aware (generated periods/inspections/history are protected) and explains what blocks it. Administrators (or roles delegated <code>system.force_delete</code> and <code>inspection_periods.view</code>) also get <strong>Force delete</strong> on schedules/slots and a dedicated <strong>Administration → Inspection Periods</strong> page, which permanently deletes the selected item together with its dependent periods, requirements, inspections/answers, and linked damage reports in one transaction. Use force delete only for disposable data; otherwise deactivate the slot/schedule or set an end date to stop future use while keeping history.</li>
      </ul>
    </li>
    <li>Periods/requirements are tracked with live statuses (pending → overdue/missed as applicable; reinspection can be required). Time handling follows the configured schedule/timezone logic stored consistently for operations.</li>
    <li>Use <strong>Inspection Register</strong> (admin) to monitor outstanding requirements and submitted inspections across the system.</li>
  </ol>
  <div class="alert alert-light border small mb-0 mt-2">
    <strong>Administrator resources:</strong> the detailed demo/presentation flow is available in <a href="<?= e(route('admin.walkthrough')) ?>">System Walkthrough</a>. Visibility of Executive/Authority guide pages for non-admin users can be controlled in <strong>Settings → Guides &amp; walkthrough access</strong>.
  </div>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">4. Operational workflow (day-to-day)</h3>
  <ol class="mb-0">
    <li><strong>IT Executives</strong>: open <em>My Inspections</em>, start an assigned/claimable pending or reinspection-required requirement, complete the checklist, add remarks, and submit. Submitted inspections record results and can flag issues (including damage-relevant outcomes) per item responses.</li>
    <li><strong>Reinspection</strong>: authorized users can request reinspection from a submitted inspection only while that slot's catch-up window is still open. Once the window closes at 21:00 (Monday closes Wednesday, Tuesday closes Thursday, Wednesday/Thursday close Friday), the request action is hidden and blocked because the executive could no longer submit the follow-up.</li>
    <li><strong>Damage Reports</strong>: report and track equipment damage/issues from the Damage Reports area; update status/notes as work progresses according to your permissions.</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">5. Reports, exports, and secure sharing</h3>
  <ol class="mb-0">
    <li>Open <strong>Reports</strong> to view: weekly summary, damage & maintenance, block-wise, lab history, executive compliance, outstanding/overdue/missed, and checklist failure analysis.</li>
    <li>Apply filters (e.g. date range, block/lab/exec/status where available) and export as <strong>CSV</strong> (always available) or <strong>PDF</strong> (when Dompdf is installed). Exports include the report title, university/system identity, generation time in the university timezone, and readable filter details. PDFs use the dedicated monogram and only the filter fields enabled in Settings; the date range is enabled by default. Each export is logged in Report Generation History.</li>
    <li><strong>Secure sharing</strong>: users with share permission can create authenticated, expiring shares for selected recipients. Access is restricted to the creator and listed recipients while active (not expired/revoked). Shares can be viewed in-system and revoked by creator or authorized managers. No public/unrestricted share links are provided.</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">6. Governance, settings, and readiness checks</h3>
  <ul class="mb-0">
    <li><strong>Audit trail</strong>: review sensitive actions in Audit logs (view access depends on permissions). Records cannot be edited. System administrators can purge entries older than 1–4 weeks or all entries; the cleanup itself is logged.</li>
    <li><strong>Settings</strong>: maintain university/system settings, timezone, allowed email domains, web logo, PDF monogram, and PDF filter visibility as applicable. Settings are managed configuration entries (not deletable records).</li>
    <li><strong>Permissions catalog</strong>: permission definitions are system/catalog-managed (not deletable); manage access by granting/revoking permissions and assigning roles within guard-rails.</li>
    <li><strong>Constraint-aware control</strong>: where permanent deletion is unsafe due to database/history constraints, the system blocks it and explains why and what must be removed/handled first, and suggests safe alternatives (archive/deactivate/retire/suspend).</li>
    <li><strong>Backups</strong>: regularly back up the database and <code>storage/</code> (uploads/logs) before major changes; verify restore on a test copy when preparing for production use.</li>
    <li><strong>Practical hardening</strong>: keep access permission-based, use HTTPS in production, restrict server exposure, remove dev/test scripts from web-accessible paths, and ensure PHP/session settings are appropriate for your environment.</li>
    <li><strong>Note</strong>: deployment (Windows/XAMPP, compatible shared hosting, university Linux, VPS/paid migration) is handled as a separate task and should follow environment-specific steps and checks.</li>
  </ul>
</div></div>

<div class="alert alert-info mb-0"><strong>Tip:</strong> For twice-weekly inspections, keep schedules, lab assignments, and the active checklist current, and review Outstanding/Overdue and Compliance reports regularly.</div>
