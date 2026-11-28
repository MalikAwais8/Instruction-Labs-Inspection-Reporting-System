<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RoleRepository;
use App\Services\AdminForceDeleteService;
use App\Services\PermissionService;
use App\Services\UserVisibilityService;
use App\Support\HttpException;
use App\Support\Paginator;
use App\Support\Session;

/**
 * Role administration (role-level delegation).
 */
final class RoleController extends Controller
{
    private RoleRepository $roles;

    private UserVisibilityService $visibility;

    public function __construct()
    {
        $this->roles = new RoleRepository();
        $this->visibility = new UserVisibilityService();
    }

    public function index()
    {
        $perPage = 25;
        $page = max(1, (int) $this->query('page', 1));
        $result = $this->roles->paginate($perPage, ($page - 1) * $perPage);
        $roles = $result['items'];

        $summary = [];

        foreach ($roles as $role) {
            $rows = $this->roles->permissionRowsForRole((int) $role['id']);
            $codes = [];

            foreach ($rows as $row) {
                if ($row['effect'] === 'allow') {
                    $codes[] = (string) $row['code'];
                }
            }

            $summary[(int) $role['id']] = $codes;
        }

        return $this->view('admin/roles/index', [
            'title'      => 'Roles',
            'roles'      => $roles,
            'summary'    => $summary,
            'registry'   => PermissionService::registry(),
            'paginator'  => new Paginator($roles, (int) $result['total'], $perPage, $page),
        ]);
    }

    public function store()
    {
        $code = strtolower(trim((string) $this->post('code', '')));
        $name = trim((string) $this->post('name', ''));

        $validator = $this->validate(
            ['code' => $code, 'name' => $name],
            [
                'code' => 'required|slug|max:60',
                'name' => 'required|string|max:120',
            ],
            ['code' => 'Role code', 'name' => 'Role name']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.roles.index');
        }

        if ($this->roles->findByCode($code) !== null) {
            Session::flash('error', 'A role with the code "' . $code . '" already exists.');

            return $this->redirect('admin.roles.index');
        }

        $roleId = $this->roles->create([
            'code'            => $code,
            'name'            => $name,
            'description'     => (string) $this->post('description', ''),
            'is_system'       => 0,
            'hierarchy_level' => (int) $this->post('hierarchy_level', 10),
            'created_by'      => $this->userId(),
        ]);

        Session::flash('success', 'The role "' . $name . '" has been created.');

        return $this->redirect('admin.roles.edit', ['id' => $roleId]);
    }

    public function edit()
    {
        $role = $this->roles->find($this->intParam('id'));

        if ($role === null) {
            return $this->redirect('admin.roles.index');
        }

        $rows = [];
        foreach ($this->roles->permissionRowsForRole((int) $role['id']) as $row) {
            $rows[(string) $row['code']] = $row;
        }

        return $this->view('admin/roles/edit', [
            'title'     => 'Role: ' . $role['name'],
            'role'      => $role,
            'rows'      => $rows,
            'registry'  => PermissionService::registry(),
            'holders'   => array_values(array_filter(
                $this->roles->usersWithRole((int) $role['id']),
                fn (array $holder): bool => $this->visibility->canSee((int) $this->userId(), (int) ($holder['id'] ?? 0))
            )),
            'isOwner'   => PermissionService::isOwner($this->user()),
        ]);
    }

    public function update()
    {
        $id = $this->intParam('id');
        $role = $this->roles->find($id);

        if ($role === null) {
            return $this->redirect('admin.roles.index');
        }

        $validator = $this->validate(
            ['name' => (string) $this->post('name', '')],
            ['name' => 'required|string|max:120'],
            ['name' => 'Role name']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('admin.roles.edit', ['id' => $id]);
        }

        $this->roles->update($id, [
            'name'            => (string) $this->post('name', ''),
            'description'     => (string) $this->post('description', ''),
            'hierarchy_level' => (int) $this->post('hierarchy_level', 10),
        ]);

        \App\Services\AuditService::log(
            'role.updated',
            'role',
            (string) $id,
            'Updated role ' . $role['code'],
            ['name' => (string) $this->post('name', '')],
            'notice'
        );

        PermissionService::flush();

        Session::flash('success', 'The role has been updated.');

        return $this->redirect('admin.roles.edit', ['id' => $id]);
    }

    public function permissions()
    {
        $id = $this->intParam('id');
        $role = $this->roles->find($id);

        if ($role === null) {
            return $this->redirect('admin.roles.index');
        }

        $permission = (string) $this->post('permission', '');
        $action = (string) $this->post('action', 'allow');
        $note = (string) $this->post('note', '');

        try {
            if ($action === 'revoke') {
                PermissionService::setRolePermission($this->user(), $id, $permission, false, $note !== '' ? $note : null);
                Session::flash('success', 'The permission ' . $permission . ' has been removed from the role.');
            } else {
                PermissionService::setRolePermission($this->user(), $id, $permission, true, $note !== '' ? $note : null);
                Session::flash('success', 'The permission ' . $permission . ' has been attached to the role.');
            }
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        return $this->redirect('admin.roles.edit', ['id' => $id]);
    }

    public function destroy()
    {
        $id = $this->intParam('id');
        $role = $this->roles->find($id);

        if ($role === null) {
            Session::flash('error', 'Role not found.');
            return $this->redirect('admin.roles.index');
        }

        $check = \App\Services\AdminDeletionService::forRole($id);
        if (!$check['deletable']) {
            Session::flash('error', \App\Services\AdminDeletionService::formatExplanation($check));
            return $this->redirect('admin.roles.index');
        }

        $this->roles->delete($id);

        \App\Services\AuditService::log('role.deleted', 'role', (string) $id, 'Deleted role ' . ($role['code'] ?? ''), ['role' => $role], 'notice');
        PermissionService::flush();

        Session::flash('success', 'The role has been deleted.');

        return $this->redirect('admin.roles.index');
    }

    /**
     * Administrator-only: delete a non-system role and detach it from users.
     */
    public function forceDestroy()
    {
        $id = $this->intParam('id');
        if (!$this->canAny(['system.config', 'system.force_delete'])) {
            throw new HttpException(403, 'Only an administrator or a user with force-delete access can force-delete a role.');
        }

        $role = $this->roles->find($id);
        if ($role === null) {
            Session::flash('error', 'Role not found.');

            return $this->redirect('admin.roles.index');
        }

        if ((int) ($role['is_system'] ?? 0) === 1) {
            Session::flash('error', 'System roles are protected from deletion. Edit their permissions instead, or create a custom role.');

            return $this->redirect('admin.roles.index');
        }

        try {
            $counts = AdminForceDeleteService::role($id);
        } catch (\Throwable $e) {
            Session::flash('error', 'Force delete failed and was rolled back: ' . $e->getMessage());

            return $this->redirect('admin.roles.index');
        }

        \App\Services\AuditService::log(
            'roles.force_deleted',
            'role',
            (string) $id,
            'Force-deleted role ' . ($role['code'] ?? '') . ' and detached users',
            ['role' => $role, 'deleted' => $counts],
            'warning'
        );
        PermissionService::flush();

        Session::flash('success', sprintf(
            'Force-deleted role "%s" and detached it from %d user(s).',
            (string) ($role['name'] ?? $role['code'] ?? ''),
            (int) ($counts['user_roles'] ?? 0)
        ));

        return $this->redirect('admin.roles.index');
    }
}
