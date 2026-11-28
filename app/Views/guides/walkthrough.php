<?php /** @var string $title */ ?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h2 class="h5 mb-0"><?= e($title) ?></h2>
  <span class="text-muted small">Administrator-only walkthrough for setup, operations, and presentations</span>
</div>

<div class="alert alert-warning">
  <strong>Access:</strong> This walkthrough and the administrator system guide are limited to system administrator accounts. An administrator controls the Guidelines page and the role-specific Executive/Authority guide pages separately in <em>Settings → Guides &amp; walkthrough access</em>; both are hidden from non-admin users until enabled there.
</div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">How to use this walkthrough</h3>
  <ul class="mb-0">
    <li>Use this page as a demo script when presenting the system: follow sections in order from setup to reporting.</li>
    <li>Keep changes small and practical for twice-weekly inspections (simple schedules, clear checklists, current assignments).</li>
    <li>When a delete/action is blocked, read the system explanation: it tells you why and the safe next steps (archive/deactivate/retire/remove dependencies) to preserve historical integrity.</li>
  </ul>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">1) Foundation setup (Blocks, Labs, Users, Roles, Permissions, Assignments)</h3>
  <ol class="mb-0">
    <li><strong>Blocks:</strong> Administration → Blocks. Create each building/block (code/name). You can edit, activate/deactivate, archive/restore, and delete only when dependency checks allow. System administrators also get <strong>Force delete</strong> to permanently remove a block with its labs, requirements, inspections/answers, and linked damage reports in one transaction (destructive and audited).</li>
    <li><strong>Labs:</strong> Administration → Labs. Create labs under blocks. Keep codes/names consistent (e.g. <code>INSLAB-B1</code>). Lab availability/assignment affects who can inspect. System administrators can <strong>Force delete</strong> a lab with its schedule links, requirements, inspections/answers, and linked damage reports when normal delete is blocked. Prefer archiving when history must be preserved.</li>
    <li><strong>Users:</strong> Administration → Users. Create accounts (university email domain policy applies). If password is left blank, a temporary password is shown once—capture and share it securely; users may be required to change it on first login. System administrators can <strong>Force delete</strong> an account from its detail page; this also removes the user's inspections/answers, damage reports/comments/history they authored, and report artifacts/shares they created (destructive and audited). Self-deletion, system owners, and the last permission administrator remain protected.</li>
    <li><strong>Roles &amp; Permissions:</strong> Assign roles for baseline access; grant/revoke individual or bulk permissions as needed. System administrators can <strong>Force delete</strong> a custom role, which detaches it from all assigned users (those users lose that role's permissions); system-protected roles cannot be deleted. Sensitive actions may require password re-confirmation within a time window—if prompted, confirm and resubmit the action.</li>
    <li><strong>Assignments:</strong> Administration → Assignments. Select a user and one or more labs (or optionally a whole block, which covers every lab in it) with valid date ranges. This is the single place to set responsibility; schedule target labs inherit the executive from here. Unassigned targets may still be claimable depending on permissions/workflow.</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">2) Checklist templates (what gets inspected)</h3>
  <ol class="mb-0">
    <li>Go to <strong>Checklists</strong> and create a draft template (name/code/version context as applicable).</li>
    <li>Add <strong>groups</strong> (sections) and <strong>items</strong> (questions/prompts, response type, mandatory/damage flags as needed). Draft templates support structural editing, reordering, and bulk grouping of selected items.</li>
    <li><strong>Activate</strong> the template when ready for use. Active/retired templates are protected for historical integrity (metadata edits allowed where supported; structural changes require cloning to a new draft). Retired templates can be permanently deleted only when not referenced by schedules/inspections. System administrators can <strong>Force delete</strong> a template, its groups/items, and every schedule/inspection/period/requirement/answer plus linked damage reports that use it in one transaction; items and groups can also be force-deleted from non-draft templates. Prefer cloning/retiring when history must be preserved.</li>
  </ol>
</div></div>

<div class="card mb-3" id="schedules"><div class="card-body">
  <h3 class="h6">3) Schedules &amp; slots (twice-weekly planning) — key concept</h3>
  <p>A <strong>schedule</strong> defines which <strong>checklist template</strong> applies, when the schedule is active, which <strong>labs</strong> are targeted (and optionally assigned executives), and which recurring <strong>slots</strong> (weekly inspection windows) must be completed.</p>
  <ol>
    <li><strong>Create schedule:</strong> Schedules → Create Schedule. Choose name, checklist template, <strong>how long the schedule runs</strong> (1, 2, 3 weeks or about a month), active from/to dates (optional end), timezone, and status. Save to open the schedule detail page. The chosen window is what the Generate button uses; you can change it in the detail form.</li>
    <li><strong>Add slots (Two Per Week):</strong> on the schedule detail page, use the Slots form:
      <ul>
        <li><strong>Slot #</strong>: sequence/order number (e.g. 1, 2).</li>
        <li><strong>Weekday</strong>: select the day by name (Monday–Sunday). The system stores this as the recurring weekday for the slot.</li>
        <li><strong>Label</strong>: friendly name (e.g. Slot 1, Slot 2).</li>
        <li><strong>Opens / Due</strong>: pick times using the time fields (24-hour format, e.g. <code>07:30</code>). These define the target window for that weekday in the schedule’s timezone. Passing <em>due</em> marks the item <strong>overdue</strong>, but it can still be completed during the rest of the working week. An item becomes <strong>missed</strong> only after the day of the week’s last slot ends (e.g. Friday night for a Monday–Friday schedule). Both weekly slots must be completed; a late submission is recorded as late.</li>
        <li>Click <strong>Add Slot</strong>. Example for twice weekly: Slot 1 on Monday 07:30–21:00 and Slot 2 on Thursday 07:30–21:00. To change a slot later, open <strong>Actions → Edit</strong> on that slot — no delete or force delete is needed. Existing generated periods are kept as history, so generate again after changing a weekday.</li>
      </ul>
    </li>
    <li><strong>Add target labs:</strong> choose a lab and click <strong>Add lab</strong>. The executive is taken automatically from <strong>Assignments</strong> (a lab-specific assignment wins over a block assignment), so you are not asked to pick a person twice. Each target lab is included when generating requirements.</li>
    <li><strong>Generate periods &amp; requirements:</strong> click <strong>Generate Periods &amp; Requirements</strong>. It uses the generation window chosen at creation (1, 2, 3 weeks or about a month), counted from the week of <strong>Active from</strong> — so a December schedule created in November still generates all December weeks. The generation week starts on the weekday of <strong>Active from</strong> (Monday by default), so a Friday start uses a Friday–Thursday week and still creates its Wednesday slot inside that week. For example, 2 active slots × 2 target labs × 4 weeks creates 16 requirements. Generation is safe to run again (existing items are not duplicated) and respects the schedule’s active dates. Windows that have already closed are skipped and reported.</li>
    <li><strong>Review / remove generated periods (administrator):</strong> open <strong>Administration → Inspection Periods</strong> (or <strong>Generated Periods</strong> on a schedule) to see generated periods with requirement/inspection counts. Normal delete works when no inspections exist. <strong>Force delete</strong> permanently removes the period plus its requirements, inspections/answers, and linked damage reports in one transaction. The same administrator force delete is available on schedules and slots. Prefer deactivation/normal delete when history must be preserved; force delete is destructive and audited.</li>
  </ol>
  <div class="alert alert-info mb-0">
    <strong>Why the executive dashboard may show multiple inspections (e.g. 3):</strong> requirements are created per <em>slot × lab × generated week</em> for the saved range. For example, 2 slots and 2 labs over 4 weeks create 16 requirements. The executive sees items actionable to them (pending/overdue/reinspection-required) based on assignment/permissions and current status—so the count may be 2, 3, or another number depending on range, status (submitted/missed/closed), timing, and assignment. <strong>Start Inspection is only available while that window is open</strong>; future-dated items show “Not open yet” and cannot be submitted early. Use <em>My Inspections</em> and <em>Inspection Register</em> to review exact items and statuses. To stop future generation from a slot without deleting history, deactivate the slot (or the schedule).
  </div>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">4) Inspection execution (IT Executive flow)</h3>
  <ol class="mb-0">
    <li>Executive opens <strong>Inspections → My Inspections</strong>.</li>
    <li>Start an actionable requirement (pending/overdue/reinspection-required) for the correct lab and period.</li>
    <li>Complete checklist responses, add remarks where needed, and submit. Submission records results for reporting and compliance tracking.</li>
    <li>If reinspection is requested by an authorized user while the slot's catch-up window is still open, the requirement becomes actionable again for follow-up. After the window closes, reinspection is no longer offered because the follow-up could not be submitted.</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">5) Damage reporting, reports, sharing, and oversight</h3>
  <ul class="mb-0">
    <li><strong>Damage Reports:</strong> log issues with clear details/severity; track status updates according to permissions.</li>
    <li><strong>Reports:</strong> weekly summary, block-wise, lab history, executive compliance, outstanding/overdue/missed, checklist failure analysis, and damage/maintenance. Apply filters and export CSV/PDF (PDF when available). Exports include metadata and are logged.</li>
    <li><strong>Secure sharing:</strong> authenticated, expiring, revocable shares restricted to creator/authorized recipients (no public links). Share/revoke based on permissions.</li>
    <li><strong>Inspection Register, Audit, Settings:</strong> monitor all submissions/requirements, review audit events, and maintain system configuration (including guide visibility and branding) as authorized. Only system administrators can purge old audit entries.</li>
  </ul>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">6) Presentation checklist (quick demo path)</h3>
  <ol class="mb-0">
    <li>Show structure: Blocks/Labs and a sample assignment.</li>
    <li>Show active checklist template (groups/items) and explain draft vs active/retired safety.</li>
    <li>Show a schedule: explain slots with weekday names and HH:MM times, attached lab/executive, then run/describe <strong>Generate Periods &amp; Requirements</strong>.</li>
    <li>Show executive view (<em>My Inspections</em>) and how counts/requirements appear; submit or walk through a sample inspection if data exists.</li>
    <li>Show reports (filters/exports/share) and admin oversight (register/audit/settings/constraint-aware messages).</li>
  </ol>
</div></div>

<div class="alert alert-secondary mb-0">
  <strong>Readiness note:</strong> Deployment (Windows/XAMPP, compatible shared hosting, university Linux, VPS/paid migration) is handled as a separate task. Keep backups of the database and <code>storage/</code>, and verify restore before major environment changes.
</div>