<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Kernel;
use App\Services\AuthService;
use App\Services\PermissionService;
use App\Support\Container;
use App\Support\Csrf;
use App\Support\Request;
use App\Support\Response;
use App\Support\Session;

/**
 * Sign-in, sign-out and re-authentication.
 */
final class AuthController extends Controller
{
    public function home()
    {
        if (AuthService::user() !== null) {
            return $this->redirect('dashboard.index');
        }

        return $this->redirect('auth.login.form');
    }

    public function loginForm()
    {
        return $this->view('auth/login', [
            'redirect' => (string) $this->query('redirect', ''),
            'email'    => (string) $this->query('email', ''),
        ], 'layouts/blank');
    }

    public function login()
    {
        $email = (string) $this->post('email', '');
        $password = (string) $this->post('password', '');
        $redirect = (string) $this->post('redirect', '');

        $validator = $this->validate(
            ['email' => $email, 'password' => $password],
            [
                'email'    => 'required|email|max:190',
                'password' => 'required|max:200',
            ],
            ['email' => 'E-mail address', 'password' => 'Password']
        );

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            Session::flash('_old_input', ['email' => $email, 'redirect' => $redirect]);

            return $this->redirect('auth.login.form');
        }

        $result = AuthService::attempt(
            $email,
            $password,
            $this->request->ip(),
            $this->request->userAgent()
        );

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Session::flash('_old_input', ['email' => $email, 'redirect' => $redirect]);

            return $this->redirect('auth.login.form');
        }

        AuthService::login($result['user']);
        Csrf::rotate();

        $target = $redirect !== '' && strncmp($redirect, '/', 1) === 0 ? $redirect : '/dashboard';

        return $this->redirectTo($target);
    }

    public function logout()
    {
        AuthService::logout();

        Session::start();
        Session::flash('info', 'You have been signed out.');

        return $this->redirect('auth.login.form');
    }

    public function reauthForm()
    {
        return $this->view('auth/reauth', [
            'redirect'     => (string) $this->query('redirect', ''),
            'pendingToken' => (string) $this->query('pending', ''),
        ], 'layouts/blank');
    }

    public function reauth()
    {
        $password = (string) $this->post('password', '');
        $redirect = (string) $this->post('redirect', '');
        $pendingToken = (string) $this->post('pending_token', '');

        if ($password === '') {
            Session::flash('error', 'Please enter your password to continue.');

            return $this->redirectTo('/reauth?redirect=' . rawurlencode($this->safeRedirect($redirect))
                . ($pendingToken !== '' ? '&pending=' . rawurlencode($pendingToken) : ''));
        }

        if (!AuthService::reauthenticate($password)) {
            Session::flash('error', 'The password is not correct.');

            return $this->redirectTo('/reauth?redirect=' . rawurlencode($this->safeRedirect($redirect))
                . ($pendingToken !== '' ? '&pending=' . rawurlencode($pendingToken) : ''));
        }

        $pending = Session::pendingReauth();

        if ($pendingToken !== '' && $this->pendingIsValid($pending, $pendingToken)) {
            $replayed = $this->replayPending($pending);

            if ($replayed instanceof Response) {
                return $replayed;
            }

            Session::flash('error', 'Your password was confirmed, but the action could not be repeated automatically. Please try again.');

            return $this->redirectTo($this->safeRedirect((string) ($pending['return_to'] ?? '')));
        }

        if ($pendingToken !== '') {
            Session::clearPendingReauth();
            Session::flash('info', 'The confirmation expired. Please submit the action again.');

            return $this->redirectTo($this->safeRedirect((string) ($pending['return_to'] ?? $redirect)));
        }

        return $this->redirectTo($this->safeRedirect($redirect));
    }

    /**
     * @param array<string,mixed>|null $pending
     */
    private function pendingIsValid(?array $pending, string $token): bool
    {
        if ($pending === null || !hash_equals((string) ($pending['token'] ?? ''), $token)) {
            return false;
        }

        $window = (int) config('security.reauth_window_minutes', 10);
        $createdAt = (int) ($pending['created_at'] ?? 0);

        return $createdAt > 0 && ($window <= 0 || time() - $createdAt <= $window * 60);
    }

    /**
     * @param array<string,mixed> $pending
     */
    private function replayPending(array $pending): ?Response
    {
        $kernel = Container::get('kernel');

        if (!$kernel instanceof Kernel) {
            return null;
        }

        $target = (string) ($pending['path'] ?? '');
        $path = $target;
        $query = [];

        $separator = strpos($target, '?');

        if ($separator !== false) {
            $path = substr($target, 0, $separator);
            parse_str(substr($target, $separator + 1), $query);
        }

        $body = is_array($pending['post'] ?? null) ? $pending['post'] : [];
        $body['_token'] = Csrf::token();
        $body['_reauth_resume'] = (string) ($pending['token'] ?? '');

        $request = new Request('POST', $path, $query, $body, $this->request->headers());

        return $kernel->handle($request);
    }

    private function safeRedirect(string $target): string
    {
        if ($target === '' || strncmp($target, '/', 1) !== 0 || str_starts_with($target, '//')
            || strpos($target, '\\') !== false || str_starts_with($target, '/reauth')) {
            return '/dashboard';
        }

        return $target;
    }

    /**
     * Permissions of the signed-in user (used by the navigation helper).
     *
     * @return array<int,string>
     */
    protected function myPermissions(): array
    {
        $user = $this->user();

        return $user !== null ? (array) ($user['permissions'] ?? []) : [];
    }

    protected function isOwner(): bool
    {
        return PermissionService::isOwner($this->user());
    }
}
