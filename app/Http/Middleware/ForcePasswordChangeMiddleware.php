<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuthService;
use App\Support\Container;
use App\Support\Request;
use App\Support\Response;

/**
 * Forces a password change when the account still uses a temporary password.
 */
final class ForcePasswordChangeMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        $user = AuthService::user();

        if ($user === null || (int) ($user['must_change_password'] ?? 0) !== 1) {
            return $next($request);
        }

        $route = Container::get('route');
        $name = is_array($route) ? (string) ($route['name'] ?? '') : '';

        $allowed = [
            'profile.show',
            'profile.password.form',
            'profile.password',
            'auth.logout',
            'auth.reauth.form',
            'auth.reauth',
        ];

        if (in_array($name, $allowed, true)) {
            return $next($request);
        }

        return Response::redirect('/profile/password');
    }
}
