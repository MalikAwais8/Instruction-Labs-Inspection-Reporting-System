<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditRepository;
use App\Models\PermissionRepository;
use App\Models\RoleRepository;
use App\Models\UserRepository;
use App\Services\AdminForceDeleteService;
use App\Services\PermissionService;
use App\Services\SettingService;
use App\Services\UserManagementPolicy;
use App\Services\UserService;
use App\Services\UserVisibilityService;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

/**
 * User account administration.
 */
final class UserController extends Controller
{
    private UserRepository $users;

    private RoleRepository $roles;

    private UserManagementPolicy $userPolicy;

    private UserVisibilityService $visibility;

    public function __construct()
    {
        $this->users = new UserRepository();
        $this->roles = new RoleRepository();
        $this->userPolicy = new UserManagementPolicy();
        $this->visibility = new UserVisibilityService();
    }

    public function index()
    {
        $actorId = $this->userId() ?? 0;

        $filters = [
            'search'      => trim((string) $this->query('search', '')),
            'status'      => (string) $this->query('status', ''),
            'role_id'     => (int) $this->query('role_id', 0),
            'allowed_ids' => $this->visibility->allowedIds($actorId, false),
        ];

        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $result = $this->users->paginate($filters, $perPage, $offset);

        $paginator = new Paginator($result['items'], $result['total'], $perPage, $page);

        return $this->view('admin/users/index', [
            'title'      => 'User accounts',
            'users'      => $result['items'],
            'paginator'  => $paginator,
            'filters'    => $filters,
            'roles'      => $this->roleOptions($actorId),
            'queryString' => http_build_query(array_filter([
                'search'  => $filters['search'],
                'status'  => $filters['status'],
                'role_id' => $filters['role_id'] ?: null,
            ])),
        ]);
    }

    public function create()
    {
        return $this->view('admin/users/create', [
            'title'         => 'Create user account',
            'roles'         => $this->roleOptions($this->userId() ?? 0),
            'allowedDomains' => SettingService::allowedEmailDomains(),
            'passwordPolicy' => [
                'min' => (int) config('security.password_min_length', 8),
            ],
        ]);
    }

    public function store()
    {
        $email = (string) $this->post('email', '');
        $fullName = (string) $this->post('full_name', '');
        $password = (string) $this->post('password', '');
        $roleIds = array_map('intval', (array) $this->post('role_ids', []));

        $allowedRoleIds = $this->userPolicy->allowedRoleIds($this->userId() ?? 0);
        if ($allowedRoleIds !== null) {
            // Manager IT can only create IT Executive accounts, regardless of
            // what was submitted in the form.
            $roleIds = $allowedRoleIds;
        }

        $validator = $this->validate(
            [
                'full_name' => $fullName,
                'email'     => $email,
                'password'  => $password,
                'phone'     => (string) $this->post('phone', ''),
            ],
            [
                'full_name' => 'required|string|max:150',
                'email'     => 'required|email|domain|max:190',
                'password'  => $password === '' ? '' : 'required|max:200',
                'phone'     => 'regex:/^\d{0,' . phone_max_digits() . '}$/',
            ],
            ['full_name' => 'Full name', 'email' => 'E-mail address', 'password' => 'Password', 'phone' => 'Phone number']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.users.create');
        }

        $temporary = null;

        if ($password === '') {
            $temporary = \App\Services\AuthService::generateTemporaryPassword();
            $password = $temporary;
        }

        try {
            $result = UserService::create([
                'full_name'            => $fullName,
                'email'                => $email,
                'password'             => $password,
                'employee_code'        => (string) $this->post('employee_code', ''),
                'phone'                => (string) $this->post('phone', ''),
                'designation'          => (string) $this->post('designation', ''),
                'status'               => (string) $this->post('status', 'active'),
                'role_ids'             => $roleIds,
                'must_change_password' => $temporary !== null ? 1 : 0,
            ], $this->userId());
        } catch (\Throwable $e) {
            Session::flash('error', 'The account could not be created. ' . $e->getMessage());
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.users.create');
        }

        if (!$result['success']) {
            Session::flash('error', $result['message'] . ' ' . implode(' ', $result['errors']));
            $this->rememberInput($this->request->all());

            return $this->redirect('admin.users.create');
        }

        Session::flash('success', $result['message']);

        if ($temporary !== null) {
            // Keep the secret out of the toast. The account detail screen
            // consumes this one-time flash and renders it in a copyable field.
            Session::flash('temporary_password', $temporary);
        }

        return $this->redirect('admin.users.show', ['id' => $result['user_id']]);
    }

    public function show()
    {
        $id = $this->intParam('id');
        $actorId = $this->userId() ?? 0;
        $this->assertTargetAllowed($actorId, $id);

        $user = $this->users->find($id);

        if ($user === null) {
            return $this->redirect('admin.users.index');
        }

        $audit = new AuditRepository();
        $userAudit = $audit->paginate(['entity_type' => 'user', 'entity_id' => (string) $id], 50, 0)['items'];

        return $this->view('admin/users/show', [
            'title'      => (string) $user['full_name'],
            'user'       => $user,
            'roles'      => $this->roles->rolesOfUser($id),
            'allRoles'   => $this->roleOptions($actorId),
            'effective'  => PermissionService::effectivePermissions($id),
            'direct'     => $this->roles->permissionRowsForUser($id),
            'audit'      => $userAudit,
            'canDelegate' => $this->can('permissions.delegate'),
            'canDeleteUsers' => $this->userPolicy->canDeleteUsers($actorId),
            'isManagerScoped' => $this->userPolicy->isLimitedToExecutives($actorId),
            'isOwner'    => PermissionService::isOwner($user),
            'temporaryPassword' => (string) Session::getFlash('temporary_password', ''),
        ]);
    }

    public function edit()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        $user = $this->users->find($id);

        if ($user === null) {
            return $this->redirect('admin.users.index');
        }

        return $this->view('admin/users/edit', [
            'title'   => 'Edit ' . $user['full_name'],
            'user'    => $user,
            'roles'   => $this->roleOptions($this->userId() ?? 0),
            'allowedDomains' => SettingService::allowedEmailDomains(),
        ]);
    }

    public function update()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        $user = $this->users->find($id);

        if ($user === null) {
            return $this->redirect('admin.users.index');
        }

        $validator = $this->validate(
            [
                'full_name' => (string) $this->post('full_name', ''),
                'email'     => (string) $this->post('email', ''),
                'phone'     => (string) $this->post('phone', ''),
            ],
            [
                'full_name' => 'required|string|max:150',
                'email'     => 'required|email|domain|max:190',
                'phone'     => 'regex:/^\d{0,' . phone_max_digits() . '}$/',
            ],
            ['full_name' => 'Full name', 'email' => 'E-mail address', 'phone' => 'Phone number']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.users.edit', ['id' => $id]);
        }

        $result = UserService::update($id, [
            'full_name'     => (string) $this->post('full_name', ''),
            'email'         => (string) $this->post('email', ''),
            'employee_code' => (string) $this->post('employee_code', ''),
            'phone'         => (string) $this->post('phone', ''),
            'designation'   => (string) $this->post('designation', ''),
        ], $this->userId());

        if (!$result['success']) {
            Session::flash('error', $result['message'] . ' ' . implode(' ', $result['errors']));

            return $this->redirect('admin.users.edit', ['id' => $id]);
        }

        Session::flash('success', $result['message']);

        return $this->redirect('admin.users.show', ['id' => $id]);
    }

    public function roles()
    {
        $id = $this->intParam('id');
        $actorId = $this->userId() ?? 0;
        $this->assertTargetAllowed($actorId, $id);

        if ($this->users->find($id) === null) {
            return $this->redirect('admin.users.index');
        }

        $roleIds = array_map('intval', (array) $this->post('role_ids', []));
        $allowedRoleIds = $this->userPolicy->allowedRoleIds($actorId);
        if ($allowedRoleIds !== null) {
            $roleIds = array_values(array_intersect($roleIds, $allowedRoleIds));
            if ($roleIds === []) {
                $roleIds = $allowedRoleIds;
            }
        }

        $result = UserService::assignRoles($id, $roleIds, $this->userId());

        Session::flash($result['success'] ? 'success' : 'error', $result['message']);

        return $this->redirect('admin.users.show', ['id' => $id]);
    }

    public function status()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        $status = (string) $this->post('status', '');

        if (!in_array($status, ['active', 'suspended', 'inactive'], true)) {
            Session::flash('error', 'Unknown account status.');

            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        $result = UserService::setStatus($id, $status, $this->userId());

        Session::flash($result['success'] ? 'success' : 'error', $result['message']);

        return $this->redirect('admin.users.show', ['id' => $id]);
    }

    public function password()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        if ($this->users->find($id) === null) {
            return $this->redirect('admin.users.index');
        }

        $result = UserService::resetPassword($id, $this->userId());

        if (!$result['success']) {
            Session::flash('error', $result['message']);

            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        Session::flash('success', $result['message']);
        Session::flash('temporary_password', $result['temporary_password']);

        return $this->redirect('admin.users.show', ['id' => $id]);
    }

    public function unlock()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        if ($this->users->find($id) === null) {
            return $this->redirect('admin.users.index');
        }

        $result = UserService::unlock($id, $this->userId());

        Session::flash($result['success'] ? 'success' : 'error', $result['message']);

        return $this->redirect('admin.users.show', ['id' => $id]);
    }

    public function owner()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        $isOwner = (string) $this->post('is_owner', '0') === '1';

        $result = UserService::designateOwner($id, $isOwner, $this->userId());

        Session::flash($result['success'] ? 'success' : 'error', $result['message']);

        return $this->redirect('admin.users.show', ['id' => $id]);
    }

    public function effectivePermissions()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        $user = $this->users->find($id);

        if ($user === null) {
            return $this->redirect('admin.users.index');
        }

        $effective = PermissionService::effectivePermissions($id);

        return $this->view('admin/users/effective', [
            'title'     => 'Effective permissions of ' . $user['full_name'],
            'user'      => $user,
            'effective' => $effective,
            'registry'  => PermissionService::registry(),
            'direct'    => $this->roles->permissionRowsForUser($id),
        ]);
    }

    /**
     * Delegated administration screen for one account.
     */
    public function permissionsView()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        $user = $this->users->find($id);

        if ($user === null) {
            return $this->redirect('admin.users.index');
        }

        $direct = [];
        foreach ($this->roles->permissionRowsForUser($id) as $row) {
            $direct[(string) $row['code']] = $row;
        }

        return $this->view('admin/users/permissions', [
            'title'     => 'Delegated permissions for ' . $user['full_name'],
            'user'      => $user,
            'registry'  => PermissionService::registry(),
            'direct'    => $direct,
            'effective' => PermissionService::effectivePermissions($id),
        ]);
    }

    /**
     * Delegated administration: allow / deny / revoke a single permission.
     */
    public function permissions()
    {
        $id = $this->intParam('id');
        $this->assertTargetAllowed($this->userId() ?? 0, $id);

        $permission = (string) $this->post('permission', '');
        $action = (string) $this->post('action', 'allow');
        $note = (string) $this->post('note', '');

        if ($this->users->find($id) === null) {
            return $this->redirect('admin.users.index');
        }

        try {
            if ($action === 'revoke') {
                PermissionService::revokeFromUser($this->user(), $id, $permission);
                Session::flash('success', 'The permission ' . $permission . ' has been revoked.');
            } else {
                PermissionService::grantToUser($this->user(), $id, $permission, $note !== '' ? $note : null, $action === 'deny' ? 'deny' : 'allow');
                Session::flash('success', 'The permission ' . $permission . ' has been set to ' . $action . '.');
            }
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('admin.users.permissions.view', ['id' => $id]);
    }

    public function archive()
    {
        $id = $this->intParam('id');
        $actorId = $this->userId() ?? 0;
        $this->userPolicy->assertCanDelete($actorId);
        $this->assertTargetAllowed($actorId, $id);

        $user = $this->users->find($id);

        if ($user === null) {
            // allow archiving even if already soft-deleted? find() excludes deleted
            $user = Database::fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $id]);
            if ($user === null) {
                Session::flash('error', 'User not found.');
                return $this->redirect('admin.users.index');
            }
        }

        $check = \App\Services\AdminDeletionService::forUser($id, $this->userId());
        // archive is allowed as safe alternative except critical guards (self/owner)
        $critical = [];
        if ($this->userId() === $id) {
            $critical[] = 'You cannot archive your own account while signed in.';
        }
        if ((int) ($user['is_system_owner'] ?? 0) === 1) {
            $critical[] = 'Cannot archive a system owner account. Transfer/remove system ownership first and ensure another active system owner remains.';
        }
        // if user is last permission admin and active, archiving deactivates access - mirror setStatus guard
        if (\App\Services\PermissionService::has($id, 'permissions.delegate') && \App\Services\PermissionService::countActiveHoldersOf('permissions.delegate', $id) === 0) {
            $critical[] = 'This account is the last active permission administrator. Grant delegation to another account first.';
        }
        if ($critical !== []) {
            Session::flash('error', 'Cannot archive this account: ' . implode(' ', $critical) . ' ' . \App\Services\AdminDeletionService::formatExplanation($check));
            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        $this->users->archive($id);
        \App\Services\AuditService::log('user.archived', 'user', (string) $id, 'Archived user ' . ($user['email'] ?? ''), ['user_id' => $id], 'notice');
        \App\Services\PermissionService::flush();

        Session::flash('success', 'The account has been archived (soft-deleted) and deactivated. Historical records remain intact. ' . (($check['blockers'] ?? []) !== [] ? 'Note: ' . \App\Services\AdminDeletionService::formatExplanation($check) : ''));

        return $this->redirect('admin.users.index');
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $actorId = $this->userId() ?? 0;
        $this->userPolicy->assertCanDelete($actorId);
        $this->assertTargetAllowed($actorId, $id);

        $user = Database::fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $id]);

        if ($user === null) {
            Session::flash('error', 'User not found.');
            return $this->redirect('admin.users.index');
        }

        $check = \App\Services\AdminDeletionService::forUser($id, $this->userId());
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));
            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        try {
            $this->users->hardDelete($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Cannot permanently delete this user due to database constraints. ' . \App\Services\AdminDeletionService::formatExplanation($check) . ' Technical detail: ' . $e->getMessage());
            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        \App\Services\AuditService::log('user.deleted', 'user', (string) $id, 'Permanently deleted user ' . ($user['email'] ?? ''), ['user' => ['id' => $id, 'email' => $user['email'] ?? null]], 'security');
        \App\Services\PermissionService::flush();

        Session::flash('success', 'The user account has been permanently deleted.');

        return $this->redirect('admin.users.index');
    }

    /**
     * Administrator-only destructive delete: removes the account and all
     * historical records that reference it (inspections/answers, damage
     * reports/history/comments, report generations/shares).
     */
    public function forceDestroy()
    {
        $id = $this->intParam('id');
        $actorId = $this->userId() ?? 0;
        $this->userPolicy->assertCanDelete($actorId);
        $this->assertTargetAllowed($actorId, $id);

        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a user account.');
        }

        $user = Database::fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $id]);
        if ($user === null) {
            Session::flash('error', 'User not found.');

            return $this->redirect('admin.users.index');
        }

        if ($id === $this->userId()) {
            Session::flash('error', 'You cannot force-delete your own account while signed in.');

            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        if ((int) ($user['is_system_owner'] ?? 0) === 1) {
            Session::flash('error', 'System owner accounts cannot be force-deleted. Transfer ownership first and keep at least one active owner.');

            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        if (PermissionService::has($id, 'permissions.delegate') && PermissionService::countActiveHoldersOf('permissions.delegate', $id) === 0) {
            Session::flash('error', 'This account is the last active permission administrator. Grant delegation to another account before force-deleting it.');

            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        try {
            $counts = AdminForceDeleteService::user($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.users.show', ['id' => $id]);
        }

        \App\Services\AuditService::log(
            'user.force_deleted',
            'user',
            (string) $id,
            'Force-deleted user ' . ($user['email'] ?? '') . ' and dependent history',
            ['user' => ['id' => $id, 'email' => $user['email'] ?? null], 'deleted' => $counts],
            'security'
        );
        PermissionService::flush();

        Session::flash('success', sprintf(
            'Force-deleted user "%s" with %d inspection(s), %d answer(s), %d damage report(s), %d comment(s) and %d report artifact(s).',
            (string) ($user['email'] ?? ''),
            (int) ($counts['inspections'] ?? 0),
            (int) ($counts['inspection_answers'] ?? 0),
            (int) ($counts['damage_reports'] ?? 0),
            (int) ($counts['damage_comments'] ?? 0),
            (int) (($counts['report_generations'] ?? 0) + ($counts['report_shares'] ?? 0))
        ));

        return $this->redirect('admin.users.index');
    }

    /**
     * Roles that may be assigned by the signed-in actor.
     *
     * @return array<int,array<string,mixed>>
     */
    private function roleOptions(int $actorId): array
    {
        $roles = $this->roles->all();
        $allowed = $this->userPolicy->allowedRoleIds($actorId);

        if ($allowed === null) {
            return $roles;
        }

        return array_values(array_filter(
            $roles,
            static fn (array $role): bool => in_array((int) $role['id'], $allowed, true)
        ));
    }

    private function assertTargetAllowed(int $actorId, int $targetId): void
    {
        $this->userPolicy->assertCanManage($actorId, $targetId);

        if (!$this->visibility->canSee($actorId, $targetId)) {
            throw new HttpException(403, 'The selected account is not available.');
        }
    }
}
