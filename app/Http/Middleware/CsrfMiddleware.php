<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Config;
use App\Support\Csrf;
use App\Support\Request;
use App\Support\Response;

/**
 * CSRF verification for state-changing requests.
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $next($request);
        }

        $token = $request->post((string) Config::get('security.csrf_form_field', '_token'));
        $header = $request->header((string) Config::get('security.csrf_header_name', 'X-CSRF-Token'), '');

        if (!is_string($token) || $token === '') {
            $token = (string) $header;
        }

        if (Csrf::verify($token)) {
            return $next($request);
        }

        return Response::html(
            \App\Support\View::render('errors/csrf', [
                'message' => 'The security token was missing or has expired. Please try again.',
            ], 'layouts/blank'),
            419
        );
    }
}
