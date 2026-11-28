<?php /** @var string $title */ ?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <h2 class="h5 mb-0"><?= e($title) ?></h2>
  <span class="text-muted small">Step-by-step for Higher Authorities (current system)</span>
</div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">1. Access and sign in</h3>
  <ol class="mb-0">
    <li>Sign in using the account provided by the system administrator (university email and password).</li>
    <li>Your dashboard and navigation will reflect the permissions granted to your role (viewing reports, registers, and summaries as applicable).</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">2. Monitor inspection performance</h3>
  <ol class="mb-0">
    <li>Open <strong>Reports</strong> for an overview of inspection activity and compliance. Key reports include:
      <ul>
        <li><strong>Weekly Inspection Summary</strong> – totals and outcomes over a selected period.</li>
        <li><strong>Executive Compliance</strong> – assigned vs submitted/pending/overdue/missed by executive (based on live requirement statuses).</li>
        <li><strong>Outstanding / Overdue / Missed</strong> – current actionable gaps and items requiring attention, including reinspection-required cases.</li>
        <li><strong>Block-wise</strong> and <strong>Lab Inspection History</strong> – distribution and history by location/lab.</li>
        <li><strong>Checklist Failure Analysis</strong> – frequently failed items to identify recurring issues.</li>
        <li><strong>Damage & Maintenance</strong> – reported issues by severity/status and lab.</li>
      </ul>
    </li>
    <li>Use date and other available filters to focus on the relevant period (e.g. recent twice-weekly cycles).</li>
    <li><strong>Context:</strong> inspection requirements are generated from schedules (recurring weekday/time slots per lab, typically for the current and next week). “Pending”, “overdue”, and “missed” reflect live requirement status over time, so counts may change as periods progress and submissions are made.</li>
  </ol>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">3. Exports and shared reports</h3>
  <ul class="mb-0">
    <li>Export reports as <strong>CSV</strong> (always available) or <strong>PDF</strong> (when supported on the server). Exports include generation time and filter metadata for traceability.</li>
    <li>View <strong>shared reports</strong> that have been securely shared with you. Shared access is authenticated, time-limited (expiry), and may be revoked; access is restricted to authorized recipients/creators.</li>
    <li>Use exported/shared reports for reviews, meetings, and follow-up actions with relevant teams.</li>
  </ul>
</div></div>

<div class="card mb-3"><div class="card-body">
  <h3 class="h6">4. Registers and oversight (if permitted)</h3>
  <ul class="mb-0">
    <li><strong>Inspection Register</strong> (when accessible): review submitted inspections and outstanding requirements in one place for operational oversight.</li>
    <li><strong>Damage Reports</strong>: monitor open/resolved issues to ensure timely maintenance response.</li>
    <li><strong>Audit trail</strong> (if permitted): review logged sensitive actions for accountability.</li>
  </ul>
</div></div>

<div class="alert alert-info mb-0"><strong>Oversight focus:</strong> Track on-time submissions, overdue/missed requirements, recurring checklist failures, and unresolved damage to support continuous improvement of lab conditions.</div>
