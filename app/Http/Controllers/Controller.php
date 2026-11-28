<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PermissionService;
use App\Support\Csrf;
use App\Support\Request;
use App\Support\Response;
use App\Support\Router;
use App\Support\Session;
use App\Support\Validator;
use App\Support\View;

/**
 * Base controller with the helpers every screen needs.
 */
abstract class Controller
{
    protected Request $request;

    /** @var array<string,mixed> */
    protected array $params = [];

    public function setContext(Request $request, array $params = []): void
    {
        $this->request = $request;
        $this->params = $params;
    }

    /**
     * @param array<string,mixed> $data
     */
    protected function view(string $template, array $data = [], string $layout = 'layouts/app'): Response
    {
        $data['flash'] = [
            'success' => Session::getFlash('success'),
            'error'   => Session::getFlash('error'),
            'info'    => Session::getFlash('info'),
        ];

        $data['auth_user'] = PermissionService::currentUser();
        if (!isset($data['current_route'])) {
            $route = \App\Support\Container::get('route');
            if (is_array($route)) {
                $data['current_route'] = (string) ($route['name'] ?? '');
            }
        }

        return Response::html(View::render($template, $data, $layout));
    }

    /**
     * @param array<string,scalar> $params
     */
    protected function redirect(string $routeName, array $params = [], int $status = 302): Response
    {
        return Response::redirect(route($routeName, $params), $status);
    }

    protected function redirectTo(string $url, int $status = 302): Response
    {
        return Response::redirect($url, $status);
    }

    /**
     * @param array<string,mixed> $data
     */
    protected function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    /**
     * @return array<string,mixed>|null
     */
    protected function user(): ?array
    {
        return PermissionService::currentUser();
    }

    protected function userId(): ?int
    {
        $user = $this->user();

        return $user !== null ? (int) $user['id'] : null;
    }

    protected function can(string $permission): bool
    {
        return PermissionService::has($this->user(), $permission);
    }

    /**
     * @param array<int,string> $permissions
     */
    protected function canAny(array $permissions): bool
    {
        return PermissionService::canAny($this->user(), $permissions);
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,string> $rules
     * @param array<string,string> $labels
     */
    protected function validate(array $data, array $rules, array $labels = []): Validator
    {
        return Validator::make($data, $rules, $labels);
    }

    /**
     * Remember the submitted values so a re-rendered form is not empty.
     *
     * @param array<string,mixed> $input
     */
    protected function rememberInput(array $input): void
    {
        unset($input['password'], $input['password_confirmation'], $input['current_password'], $input['_token']);

        Session::flash('_old_input', $input);
    }

    protected function csrfField(): string
    {
        return Csrf::field();
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    protected function input(string $key, $default = null)
    {
        return $this->request->input($key, $default);
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    protected function query(string $key, $default = null)
    {
        return $this->request->queryParam($key, $default);
    }

    protected function post(string $key, $default = null)
    {
        return $this->request->post($key, $default);
    }

    protected function param(string $key, $default = null)
    {
        return $this->params[$key] ?? $default;
    }

    protected function intParam(string $key): int
    {
        return (int) ($this->params[$key] ?? 0);
    }
}
