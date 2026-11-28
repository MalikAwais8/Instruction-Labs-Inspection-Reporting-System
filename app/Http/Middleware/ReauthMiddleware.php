<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Request;
use App\Support\Response;
use App\Support\Session;

/**
 * Sensitive administrative actions require a recent password confirmation.
 *
 * The original POST is kept in the session so it can be repeated automatically
 * after the password is confirmed. Without this, the user is sent back to the
 * form and their changes are lost.
 */
final class ReauthMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        $pending = Session::pendingReauth();

        if (Session::reauthenticatedRecently()) {
            // This is the automatic replay after a successful confirmation.
            if (is_array($pending)
                && hash_equals((string) ($pending['token'] ?? ''), (string) $request->post('_reauth_resume', ''))) {
                Session::clearPendingReauth();
            }

            return $next($request);
        }

        $target = $this->actionTarget($request);

        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            if ($_FILES === [] && $target !== '') {
                $post = $request->body();
                unset($post['_token'], $post['_reauth_resume']);

                $token = bin2hex(random_bytes(16));

                Session::setPendingReauth([
                    'token'      => $token,
                    'path'       => $target,
                    'return_to'  => $this->returnTo($request),
                    'post'       => $post,
                    'created_at' => time(),
                ]);

                Session::flash('info', 'Confirm your password to complete the action.');

                return Response::redirect('/reauth?redirect=' . rawurlencode($target)
                    . '&pending=' . rawurlencode($token));
            }

            // File uploads cannot be replayed from session data.
            Session::flash('info', 'Password confirmed. Please submit the action again.');

            return Response::redirect('/reauth?redirect=' . rawurlencode($this->returnTo($request)));
        }

        // Avoid redirect loops to reauth itself and keep target as an app-relative path.
        if ($target === '' || strncmp($target, '/', 1) !== 0 || str_starts_with($target, '/reauth')) {
            $target = '/dashboard';
        }

        return Response::redirect('/reauth?redirect=' . rawurlencode($target));
    }

    /**
     * App-relative action path, including its query string.
     */
    private function actionTarget(Request $request): string
    {
        $path = $request->path();
        $query = http_build_query($request->query());

        return $query === '' ? $path : $path . '?' . $query;
    }

    /**
     * Best-effort page to return to if the automatic replay cannot run.
     */
    private function returnTo(Request $request): string
    {
        $referer = (string) $request->header('referer', '');
        $path = '';

        if ($referer !== '') {
            $parts = parse_url($referer);

            if (is_array($parts)) {
                $path = (string) ($parts['path'] ?? '');
                if (isset($parts['query']) && $parts['query'] !== '') {
                    $path .= '?' . $parts['query'];
                }
            }
        }

        $base = rtrim(Request::basePath(), '/');

        if ($base !== '' && strpos($path, $base) === 0) {
            $path = (string) substr($path, strlen($base));
        }

        if ($path === '' || strncmp($path, '/', 1) !== 0 || str_starts_with($path, '//')
            || str_starts_with($path, '/reauth')) {
            return '/dashboard';
        }

        return $path;
    }
}
