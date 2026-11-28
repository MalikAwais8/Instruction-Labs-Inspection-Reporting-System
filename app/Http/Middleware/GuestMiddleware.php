<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuthService;
use App\Support\Request;
use App\Support\Response;

/**
 * Keeps signed-in users away from guest-only pages (login, password reset).
 */
final class GuestMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        if (AuthService::user() !== null) {
            return Response::redirect('/dashboard');
        }

        return $next($request);
    }
}
