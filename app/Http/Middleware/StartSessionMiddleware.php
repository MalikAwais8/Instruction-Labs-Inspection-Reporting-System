<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AuthService;
use App\Support\Request;
use App\Support\Response;
use App\Support\Session;

/**
 * Starts the session, applies the idle/absolute timeouts and exposes the
 * signed-in user to the container.
 */
final class StartSessionMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        Session::start();

        if (!Session::enforceTimeouts()) {
            Session::invalidate();
            Session::start();
            Session::flash('error', 'Your session has expired. Please sign in again.');

            return Response::redirect('/login');
        }

        Session::ageFlash();

        if (Session::isAuthenticated()) {
            $user = AuthService::user();

            if ($user === null) {
                Session::flash('error', 'Your account is no longer active. Please contact the administrator.');

                return Response::redirect('/login');
            }
        }

        return $next($request);
    }
}
