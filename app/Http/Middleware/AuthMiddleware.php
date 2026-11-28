<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuthService;
use App\Support\Request;
use App\Support\Response;

/**
 * Requires an authenticated session.
 */
final class AuthMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        $user = AuthService::user();

        if ($user === null) {
            $target = $request->path();

            if ($target === '/') {
                $target = '/dashboard';
            }

            return Response::redirect('/login?redirect=' . rawurlencode($target));
        }

        return $next($request);
    }
}
