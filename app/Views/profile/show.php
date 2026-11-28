<?php
/**
 * @var array<string,mixed> $user
 * @var array<int,array<string,mixed>> $roles
 * @var bool $owner
 */
$fullName = trim((string) ($user['full_name'] ?? ''));
$nameParts = preg_split('/\s+/', $fullName) ?: [];
$initials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= strtoupper(mb_substr($part, 0, 1));
}
if ($initials === '') {
    $initials = 'U';
}
$email = (string) ($user['email'] ?? '');
$detailItems = [
    'Employee code' => (string) ($user['employee_code'] ?? '—'),
    'Designation'   => (string) ($user['designation'] ?? '—'),
    'Time zone'     => (string) ($user['timezone'] ?? 'University default'),
    'Member since'  => format_date($user['created_at'] ?? null),
    'Last sign-in'  => format_datetime($user['last_login_at'] ?? null),
];
?>
<div class="profile-shell">
    <div class="card profile-hero shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="profile-avatar" aria-hidden="true"><?= e($initials) ?></div>
            <div class="flex-grow-1 min-w-0">
                <p class="text-uppercase small text-secondary mb-1">My profile</p>
                <h1 class="h3 mb-1 text-break"><?= e($fullName !== '' ? $fullName : 'Account holder') ?></h1>
                <p class="small mb-2 text-break"><?= e($email !== '' ? $email : 'No e-mail address on file') ?></p>
                <div class="d-flex flex-wrap gap-1">
                    <?= status_badge((string) ($user['status'] ?? 'active')) ?>
                    <?php if ($owner): ?>
                        <span class="badge text-bg-light border">System owner</span>
                    <?php endif; ?>
                    <?php if ($roles === []): ?>
                        <span class="badge text-bg-secondary">No role assigned</span>
                    <?php else: ?>
                        <?php foreach ($roles as $role): ?>
                            <span class="badge text-bg-light border"><?= e((string) ($role['name'] ?? $role['code'] ?? '')) ?></span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <a href="<?= e(route('profile.password.form')) ?>" class="btn btn-outline-light btn-sm">
                <?= icon('shield') ?> Change password
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header profile-card-header">
                    <h2 class="h6 mb-0">Personal information</h2>
                    <p class="small text-secondary mb-0">Keep your contact details current for inspection records and share notifications.</p>
                </div>
                <div class="card-body">
                    <form method="post" action="<?= e(route('profile.update')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="full_name" class="form-label small">Full name</label>
                                <input type="text" class="form-control" id="full_name" name="full_name"
                                       value="<?= e($fullName) ?>" required maxlength="150">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="email" class="form-label small">E-mail address</label>
                                <input type="email" class="form-control" id="email" value="<?= e($email) ?>" disabled>
                                <div class="form-text">Managed by the university account administrator.</div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="phone" class="form-label small">Phone number</label>
                                <input type="text" class="form-control" id="phone" name="phone" inputmode="numeric" pattern="[0-9]*"
                                       value="<?= e((string) ($user['phone'] ?? '')) ?>" maxlength="<?= e((string) phone_max_digits()) ?>">
                                <div class="form-text">Digits only, at most <?= e((string) phone_max_digits()) ?> digits.</div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">Save changes</button>
                            <a href="<?= e(route('dashboard.index')) ?>" class="btn btn-outline-secondary">Back to dashboard</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header profile-card-header">
                    <h2 class="h6 mb-0">Account information</h2>
                    <p class="small text-secondary mb-0">Identity and sign-in details attached to this account.</p>
                </div>
                <div class="card-body">
                    <dl class="profile-details mb-0">
                        <?php foreach ($detailItems as $label => $value): ?>
                            <div class="profile-detail-row">
                                <dt><?= e($label) ?></dt>
                                <dd><?= e($value !== '' ? $value : '—') ?></dd>
                            </div>
                        <?php endforeach; ?>
                        <div class="profile-detail-row">
                            <dt>Status</dt>
                            <dd><?= status_badge((string) ($user['status'] ?? 'active')) ?></dd>
                        </div>
                        <div class="profile-detail-row">
                            <dt>System owner</dt>
                            <dd><?= $owner ? 'Yes' : 'No' ?></dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mt-4">
        <div class="card-header profile-card-header">
            <h2 class="h6 mb-0">Roles</h2>
            <p class="small text-secondary mb-0">Roles determine the areas and actions available in this system.</p>
        </div>
        <div class="card-body">
            <?php if ($roles === []): ?>
                <p class="small text-secondary mb-0">No role has been assigned yet. Contact the System Administrator if this looks incorrect.</p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($roles as $role): ?>
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="profile-role-card h-100">
                                <div class="mb-2">
                                    <span class="fw-semibold"><?= e((string) ($role['name'] ?? $role['code'] ?? '')) ?></span>
                                </div>
                                <p class="small text-secondary mb-2">
                                    <?= e(trim((string) ($role['description'] ?? '')) !== ''
                                        ? (string) $role['description']
                                        : 'No description has been added for this role.') ?>
                                </p>
                                <p class="small text-secondary mb-0">
                                    Assigned <?= e(format_date($role['assigned_at'] ?? null)) ?>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
