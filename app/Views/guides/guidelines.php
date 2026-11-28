<?php
/** @var string $title */
$currentUser = \App\Services\PermissionService::currentUser() ?? [];
$isSystemAdmin = \App\Services\PermissionService::isOwner($currentUser) || can('system.config');
$relatedGuidesAllowed = $isSystemAdmin || \App\Services\SettingService::bool('guides.allow_user_guides', false);
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h2 class="h5 mb-0"><?= e($title) ?></h2>
</div>

<div class="row g-3">
  <div class="col-lg-3">
    <div class="card"><div class="card-body">
      <div class="section-title mb-2">On this page</div>
      <nav class="nav flex-column guidelines-nav" aria-label="Guidelines sections">
        <a class="nav-link" href="#reports">Reports &amp; secure sharing</a>
        <a class="nav-link" href="#inspections">Inspections</a>
        <a class="nav-link" href="#scheduling">Scheduling &amp; generation</a>
        <a class="nav-link" href="#checklists">Checklists</a>
        <a class="nav-link" href="#damage">Damage reports</a>
        <a class="nav-link" href="#structure">Structure &amp; assignments</a>
        <a class="nav-link" href="#access">Users, roles &amp; permissions</a>
        <a class="nav-link" href="#settings">Settings &amp; branding</a>
        <a class="nav-link" href="#lifecycle">Lifecycle &amp; audit</a>
        <a class="nav-link" href="#accounts">Sign-in &amp; profile</a>
        <a class="nav-link" href="#related">Related guides</a>
      </nav>
    </div></div>
  </div>

  <div class="col-lg-9">
    <div class="card mb-3" id="reports"><div class="card-body">
      <h3 class="h6">Reports &amp; secure sharing</h3>
      <ul class="small mb-0">
        <li>The report catalogue offers a weekly inspection summary, damage &amp; maintenance, block-wise, lab history, executive compliance, outstanding/overdue/missed, checklist failure analysis and quick inspection faults.</li>
        <li>CSV/PDF exports and new shares are recorded in Report Generation History. Times are shown in the university timezone. Deleting a generated report immediately revokes every share created from it.</li>
        <li>Shares are authenticated; choose an expiry (1 hour to 30 days) or <strong>Never</strong>. Select at least one recipient before creating a share; only matching users for your role are suggested, and the System Administrator is never listed.</li>
        <li>Type in the recipient search to find a person, then click a matching result to add them. Click the × on a name to remove it. Access stays limited to the creator and selected recipients while the share is active.</li>
        <li>Recipient visibility: IT Executives may share with IT Executives and Manager IT; Manager IT may share with IT Executives, Director IT and Vice Chancellor; Director IT and Vice Chancellor may each share with Manager IT, Director IT and other Vice Chancellors; the System Administrator may share with every non-administrator role.</li>
        <li>Users without generation permission can only view reports shared with them. An administrator can grant generation, export or sharing permission if a new report is needed.</li>
        <li>If generation, export or sharing is delegated to an IT Executive, their screens, exports and share snapshots are forced to their own inspections, damage reports and assignments. A crafted executive filter cannot widen that scope. Manager IT and the System Administrator keep university-wide report data; Director IT and Vice Chancellor use reports shared with them.</li>
        <li>An IT Executive's block and lab selectors list only active assignments. A block assignment includes its labs; a lab assignment also exposes its parent block. The executive selector is limited to the signed-in account.</li>
        <li>“Share this view” uses a one-time, per-user session token: copied links cannot prefill another account, and the token disappears from the address bar after use.</li>
        <li>The dashboard's overdue and missed badges open the outstanding register with only that status. The preset is stored in the signed-in user's session, so the URL stays free of filter values.</li>
        <li>Every authorised recipient can open a shared report and download that exact view as PDF from the share page, even without the general export permission. The PDF uses the filters frozen when the share was created.</li>
        <li>Director IT and the Vice Chancellor see only reports shared with them by Manager IT. Their leadership dashboard and report centre list these active shares and offer a direct PDF download; revoked, expired and deleted shares never appear.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="inspections"><div class="card-body">
      <h3 class="h6">Inspections</h3>
      <ul class="small mb-0">
        <li>Open counts include pending, overdue and reinspection-required requirements. Dashboard charts use the same definition, with overdue highlighted as a subset of open rather than counted as a closed state.</li>
        <li>In quick checks, confirm every PC is operational and powered on. Uncheck any PC that is faulty or switched off, and uncheck any multimedia unit that is unavailable. Optional notes help the VC see what needs follow-up.</li>
        <li>Start Inspection is only available while a slot is open; future-dated items cannot be submitted early. Passed the due time an item is overdue, and becomes missed only after that slot’s catch-up window closes at 21:00 (Monday closes Wednesday, Tuesday closes Thursday, Wednesday/Thursday close Friday).</li>
        <li>Request Reinspection is available only while that same catch-up window is open. Once it closes, the follow-up could never be submitted, so the request is hidden and blocked.</li>
        <li>Manager IT and higher see an <em>All Submitted Inspections</em> register above their personal tables, with the same date, block, lab, inspector, result, failed and requirement-status filters as the admin inspection register. The Inspector/Exec filter follows the general account-visibility matrix: the administrator sees all other accounts, the VC excludes the administrator and themselves, Director IT also excludes the VC, Manager IT excludes Director IT, Vice Chancellor and themselves, and an IT Executive sees only themselves. IT Executives keep only their own work.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="scheduling"><div class="card-body">
      <h3 class="h6">Scheduling &amp; generation</h3>
      <ul class="small mb-0">
        <li>Weeks are counted from the schedule’s Active from date, and the generation week starts on that weekday (a Friday start uses a Friday–Thursday week).</li>
        <li>Slots are recurring weekly windows with weekday names and 24-hour <code>07:30</code>–<code>21:00</code> times, the university operating hours. Use Actions → Edit to change a slot without deleting it.</li>
        <li>After changing a weekday or time, generate again to create windows for the new day and reconcile stale generated periods: empty obsolete periods are removed, while periods with submitted inspections are archived but kept as history.</li>
        <li>Generation is safe to run again (existing items are not duplicated) and respects active dates. Already-closed windows are skipped and reported.</li>
        <li>Target all labs adds every lab in one action; otherwise the executive is inherited from Assignments (a lab-specific assignment wins over a block assignment).</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="checklists"><div class="card-body">
      <h3 class="h6">Checklists</h3>
      <ul class="small mb-0">
        <li>A new template starts as a draft. Add groups and items, then activate it; activation retires the previous active template.</li>
        <li>Structure (groups, items, order and wording) is frozen on active/retired templates to preserve historical integrity. Name and description may still be updated; use Clone to new version for structural changes.</li>
        <li>Bulk grouping works on draft templates only: select items, choose a target group and apply.</li>
        <li>Non-eligible items are skipped. Deletes are dependency-checked and explain what blocks them.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="damage"><div class="card-body">
      <h3 class="h6">Damage reports</h3>
      <ul class="small mb-0">
        <li>Attachments accept JPG, PNG or WebP only, up to 20 MB each and a maximum of 20 files.</li>
        <li>Record issues with clear details and severity, then track status and notes as permissions allow.</li>
        <li>Open reports are summarised by severity at the top of this register, with links that filter to all open critical, high, medium or low reports.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="structure"><div class="card-body">
      <h3 class="h6">Structure &amp; assignments</h3>
      <ul class="small mb-0">
        <li>Block codes use uppercase letters, digits, hyphen or underscore; lab codes are unique within their block.</li>
        <li>Leave an assignment end date empty for an open-ended assignment. Select one or more labs with Ctrl/Cmd + click, or choose a whole block, which covers every lab in it including labs added later.</li>
        <li>Archiving removes a block or lab from active use while keeping history. Permanent delete is dependency-checked and explains what must be removed first; administrators also get Force delete, which is destructive and audited.</li>
        <li>Lab inspection mode: existing labs use the detailed checklist; quick mode shows the configurable PC/multimedia grid. Multimedia count may be 0 for a PC-only lab; the quick form then shows only the PC grid, and the inspection record states that no multimedia is configured.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="access"><div class="card-body">
      <h3 class="h6">Users, roles &amp; permissions</h3>
      <ul class="small mb-0">
        <li>Only university e-mail domains are allowed. Passwords must be at least 8 characters and include uppercase, lowercase, a number and a special character. Leaving the password empty issues a temporary password that must be changed at first sign-in.</li>
        <li>Roles grant baseline access. A direct deny always wins over a role grant, and the System Administrator keeps a floor of core permissions.</li>
        <li>Permission definitions are system/catalog-managed. You may only grant what you hold; owner-only permissions require the System Administrator. Sensitive actions ask for password confirmation once per re-authentication window.</li>
        <li>Multiple permissions can be selected at once with Ctrl/Cmd + click. Every change is written to the audit trail.</li>
        <li>The last active System Administrator and the last permission administrator are protected. Only the owner can designate or transfer ownership.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="settings"><div class="card-body">
      <h3 class="h6">Settings &amp; branding</h3>
      <ul class="small mb-0">
        <li>Settings are stored as managed key/value configuration records, not user-deletable records. Sensitive changes ask for your password once, then save automatically.</li>
        <li>Organisation and system names can be toggled independently. Turning a name off keeps its value saved but hides it from display; the footer can be left blank to build it from those names. Leave blank to use the default footer text.</li>
        <li>Web logo: JPG, PNG or WebP up to 4 MB, size between 24 and 96 pixels and corner radius between 0 and 40 pixels. It appears on sign-in/re-authentication screens and in the sidebar when logo display is enabled.</li>
        <li>PDF monogram: plain monogram or seal with a transparent/white background, JPG/PNG/WebP up to 4 MB, size between 16 and 96 points. Only enabled filter fields are printed, and fields with no selected value are omitted.</li>
        <li>Each dashboard graph can be enabled or disabled. <strong>All eligible users</strong> keeps the built-in role audience; <strong>Selected users</strong> limits that graph to the accounts you tick in the user picker.</li>
        <li>The current-week graph combines this week's requirements (Open, Overdue, Missed by due date) with this week's submitted results (Pass, Fail by submission date). Its working week runs Monday–Friday in the university timezone, ending with Friday's close, and the graph is managed like every other dashboard graph.</li>
        <li>Lab workload lists every registered active lab in a ranked table, busiest first. Each row shows exact Open, Overdue and Missed counts plus a 100% mix bar: blue is on-track open, amber is overdue, and red is missed. The key first gives the combined Open share, then the on-track / overdue / missed split, so the three bar parts always add up to 100%.</li>
        <li>Login background: JPG, PNG or WebP up to 4 MB; the default dark gradient is used when no image is uploaded. Never hardcode an image.</li>
        <li>A fixed save bar at the bottom saves general settings or identity changes without scrolling back up.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="lifecycle"><div class="card-body">
      <h3 class="h6">Lifecycle &amp; audit</h3>
      <ul class="small mb-0">
        <li>Prefer deactivating, archiving or retiring a record when history must be kept. Normal delete works only when no dependent records reference it; the system explains the exact blockers.</li>
        <li>System Administrators can Force delete blocks, labs, users, templates, schedules and inspection periods together with their dependent data. This is destructive, audited, and only available to administrators.</li>
        <li>Archive is a soft delete: the record disappears from active use while historical records remain. Restore makes it available again when dependency checks allow.</li>
        <li>Audit entries cannot be edited. Only system administrators can purge old entries or clear the trail; the purge is recorded as a security event.</li>
        <li>When an action is blocked, read the explanation: it gives the safe next step (archive, deactivate, retire or remove dependencies).</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="accounts"><div class="card-body">
      <h3 class="h6">Sign-in &amp; profile</h3>
      <ul class="small mb-0">
        <li>The system is monitored for lab inspection integrity; unauthorized access is prohibited.</li>
        <li>E-mail address changes are handled by the System Administrator; update your password from My profile.</li>
        <li>On the profile page, each account shows only its assigned role name. Director IT and Vice Chancellor are separate roles.</li>
        <li>Sensitive actions require re-authentication. Your changes are saved automatically once confirmed.</li>
        <li>If a page is stale or the session expired, reload it and submit the form again.</li>
      </ul>
    </div></div>

    <div class="card mb-3" id="related"><div class="card-body">
      <h3 class="h6">Related guides</h3>
      <ul class="small mb-0">
        <?php if ($relatedGuidesAllowed && (can('inspections.submit') || $isSystemAdmin)): ?>
          <li><a href="<?= e(route('guides.executive')) ?>">Guide for IT Executives</a> — step-by-step inspection workflow.</li>
        <?php endif; ?>
        <?php if ($relatedGuidesAllowed && (can('reports.view') || can('inspections.view_all'))): ?>
          <li><a href="<?= e(route('guides.authority')) ?>">Guide for Higher Authorities</a> — reporting and oversight.</li>
        <?php endif; ?>
        <?php if ($isSystemAdmin): ?>
          <li><a href="<?= e(route('admin.guide')) ?>">System Guide (Admin)</a> and <a href="<?= e(route('admin.walkthrough')) ?>">System Walkthrough</a> — setup and presentation flow.</li>
        <?php endif; ?>
      </ul>
    </div></div>
  </div>
</div>
