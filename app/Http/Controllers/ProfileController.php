<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\RoleRepository;
use App\Services\PermissionService;
use App\Services\UserService;
use App\Support\Session;

/**
 * Own profile and self-service password management.
 */
final class ProfileController extends Controller
{
    public function show()
    {
        $user = $this->user();

        if ($user === null) {
            return $this->redirect('auth.login.form');
        }

        return $this->view('profile/show', [
            'title' => 'My profile',
            'user'  => $user,
            'roles' => (new RoleRepository())->rolesOfUser((int) $user['id']),
            'owner' => PermissionService::isOwner($user),
        ]);
    }

    public function update()
    {
        $user = $this->user();

        if ($user === null) {
            return $this->redirect('auth.login.form');
        }

        $validator = $this->validate(
            [
                'full_name' => (string) $this->post('full_name', ''),
                'phone'     => (string) $this->post('phone', ''),
            ],
            [
                'full_name' => 'required|string|max:150',
                'phone'     => 'nullable|string|regex:/^\d{0,' . phone_max_digits() . '}$/',
            ],
            ['full_name' => 'Full name', 'phone' => 'Phone number']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('profile.show');
        }

        $result = UserService::update((int) $user['id'], [
            'full_name' => (string) $this->post('full_name', ''),
            'phone'     => (string) $this->post('phone', ''),
        ], (int) $user['id']);

        if (!$result['success']) {
            Session::flash('error', $result['message']);

            return $this->redirect('profile.show');
        }

        Session::flash('success', $result['message']);

        return $this->redirect('profile.show');
    }

    public function passwordForm()
    {
        return $this->view('profile/password', [
            'title' => 'Change my password',
            'user'  => $this->user(),
        ]);
    }

    public function password()
    {
        $user = $this->user();

        if ($user === null) {
            return $this->redirect('auth.login.form');
        }

        $current = (string) $this->post('current_password', '');
        $new = (string) $this->post('password', '');
        $confirmation = (string) $this->post('password_confirmation', '');

        $validator = $this->validate(
            [
                'current_password'     => $current,
                'password'             => $new,
                'password_confirmation' => $confirmation,
            ],
            [
                'current_password'      => 'required',
                'password'              => 'required|confirmed',
                'password_confirmation' => 'required|same:password',
            ],
            [
                'current_password'      => 'Current password',
                'password'              => 'New password',
                'password_confirmation' => 'Password confirmation',
            ]
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));

            return $this->redirect('profile.password.form');
        }

        $result = UserService::changeOwnPassword((int) $user['id'], $current, $new);

        if (!$result['success']) {
            Session::flash('error', $result['message']);

            return $this->redirect('profile.password.form');
        }

        Session::flash('success', $result['message']);

        return $this->redirect('profile.show');
    }
}
