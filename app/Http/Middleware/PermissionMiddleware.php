<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\PermissionService;
use App\Support\Container;
use App\Support\Request;
use App\Support\Response;

/**
 * Checks the permission required by the matched route.
 *
 * Route options:
 *   'permission' => 'users.view'            one permission is required
 *   'permission' => 'a.view|b.view'         any one of the listed permissions
 *   'any_of'     => ['a.view', 'b.view']    any one of the listed permissions
 */
final class PermissionMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        $route = Container::get('route');

        if (!is_array($route)) {
            return $next($request);
        }

        $anyOf = (array) ($route['any_of'] ?? []);
        $permission = (string) ($route['permission'] ?? '');

        if ($anyOf !== []) {
            if (PermissionService::canAny(PermissionService::currentUser(), $anyOf)) {
                return $next($request);
            }
        } elseif ($permission !== '') {
            $codes = array_values(array_filter(array_map('trim', explode('|', $permission))));

            $allowed = count($codes) > 1
                ? PermissionService::canAny(PermissionService::currentUser(), $codes)
                : PermissionService::has(PermissionService::currentUser(), $codes[0]);

            if ($allowed) {
                return $next($request);
            }
        }

        return Response::html(
            \App\Support\View::render('errors/forbidden', [
                'required' => $anyOf !== [] ? $anyOf : $permission,
            ], 'layouts/app'),
            403
        );
    }
}
