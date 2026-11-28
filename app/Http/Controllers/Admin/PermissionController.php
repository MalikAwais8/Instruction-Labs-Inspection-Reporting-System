<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PermissionService;
use App\Services\UserVisibilityService;
use App\Support\Session;

/**
 * Permission registry and delegated administration.
 */
final class PermissionController extends Controller
{
    private UserVisibilityService $visibility;

    public function __construct()
    {
        $this->visibility = new UserVisibilityService();
    }

    public function index()
    {
        $registry = PermissionService::registry();
        $actorId = (int) $this->userId();
        $allowedIds = $this->visibility->allowedIds($actorId, true);

        $groups = [];
        foreach ($registry as $code => $definition) {
            $groups[(string) $definition['group']][] = $code;
        }

        $holders = [];

        foreach (array_keys($registry) as $code) {
            $holders[(string) $code] = array_values(array_filter(
                PermissionService::holdersOf((string) $code),
                static fn (array $holder): bool => in_array((int) ($holder['id'] ?? 0), $allowedIds, true)
            ));
        }

        return $this->view('admin/permissions/index', [
            'title'     => 'Permission registry',
            'registry'  => $registry,
            'groups'    => $groups,
            'holders'   => $holders,
            'users'     => $this->visibility->visible($actorId, true),
            'isOwner'   => PermissionService::isOwner($this->user()),
        ]);
    }

    public function grant()
    {
        $userId = (int) $this->post('user_id', 0);
        $permissions = $this->post('permissions', null);
        if (!is_array($permissions)) {
            $single = (string) $this->post('permission', '');
            $permissions = $single !== '' ? [$single] : [];
        }
        $permissions = array_values(array_unique(array_filter(array_map('strval', $permissions))));
        $note = (string) $this->post('note', '');

        if ($userId <= 0 || $permissions === []) {
            Session::flash('error', 'Select an account and at least one permission to grant.');

            return $this->redirect('admin.permissions.index');
        }
        if ($this->visibility->clampId((int) $this->userId(), $userId) !== $userId) {
            Session::flash('error', 'The selected account is not available.');

            return $this->redirect('admin.permissions.index');
        }

        $done = 0;
        $errors = [];
        foreach ($permissions as $permission) {
            try {
                PermissionService::grantToUser(
                    $this->user(),
                    $userId,
                    $permission,
                    $note !== '' ? $note : null,
                    'allow'
                );
                $done++;
            } catch (\Throwable $e) {
                $errors[] = $permission . ': ' . $e->getMessage();
            }
        }

        if ($done > 0) {
            Session::flash('success', $done . ' permission(s) granted.' . ($errors !== [] ? ' ' . count($errors) . ' failed.' : ''));
        }
        if ($errors !== []) {
            Session::flash($done > 0 ? 'warning' : 'error', 'Some permissions could not be granted: ' . implode(' | ', array_slice($errors, 0, 4)) . (count($errors) > 4 ? ' (+' . (count($errors) - 4) . ' more)' : ''));
        }

        return $this->redirect('admin.permissions.index');
    }

    public function revoke()
    {
        $userId = (int) $this->post('user_id', 0);
        $permissions = $this->post('permissions', null);
        if (!is_array($permissions)) {
            $single = (string) $this->post('permission', '');
            $permissions = $single !== '' ? [$single] : [];
        }
        $permissions = array_values(array_unique(array_filter(array_map('strval', $permissions))));

        if ($userId <= 0 || $permissions === []) {
            Session::flash('error', 'Select an account and at least one permission to revoke.');

            return $this->redirect('admin.permissions.index');
        }
        if ($this->visibility->clampId((int) $this->userId(), $userId) !== $userId) {
            Session::flash('error', 'The selected account is not available.');

            return $this->redirect('admin.permissions.index');
        }

        $done = 0;
        $errors = [];
        foreach ($permissions as $permission) {
            try {
                PermissionService::revokeFromUser($this->user(), $userId, $permission);
                $done++;
            } catch (\Throwable $e) {
                $errors[] = $permission . ': ' . $e->getMessage();
            }
        }

        if ($done > 0) {
            Session::flash('success', $done . ' permission(s) revoked.' . ($errors !== [] ? ' ' . count($errors) . ' failed.' : ''));
        }
        if ($errors !== []) {
            Session::flash($done > 0 ? 'warning' : 'error', 'Some permissions could not be revoked: ' . implode(' | ', array_slice($errors, 0, 4)) . (count($errors) > 4 ? ' (+' . (count($errors) - 4) . ' more)' : ''));
        }

        return $this->redirect('admin.permissions.index');
    }
}
