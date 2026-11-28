<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Minimal router with named routes and {param} placeholders.
 *
 * Route definition (routes/web.php):
 *   [
 *     'method'     => 'GET',
 *     'path'       => '/admin/users/{id}',
 *     'action'     => [Admin\UserController::class, 'show'],
 *     'name'       => 'admin.users.show',
 *     'middleware' => ['auth', 'permission'],
 *     'permission' => 'users.view',
 *     'any_of'     => ['inspections.view_own', 'inspections.view_all'],
 *   ]
 */
final class Router
{
    /** @var array<int,array<string,mixed>> */
    private array $routes = [];

    /** @var array<string,int> */
    private array $named = [];

    /** @var array<string,string> */
    private static array $parameterNames = [];

    public function add(array $route): void
    {
        $route += [
            'method'     => 'GET',
            'path'       => '/',
            'action'     => null,
            'name'       => null,
            'middleware' => [],
            'permission' => null,
            'any_of'     => [],
        ];

        $route['regex'] = self::compile($route['path']);

        $this->routes[] = $route;

        if ($route['name'] !== null) {
            $this->named[$route['name']] = (int) array_key_last($this->routes);
        }
    }

    /**
     * @param array<int,array<string,mixed>> $routes
     */
    public function addMany(array $routes): void
    {
        foreach ($routes as $route) {
            $this->add($route);
        }
    }

    /**
     * Load routes from a file or array.
     *
     * @param array<int,array<string,mixed>>|string $routes
     */
    public function load($routes): void
    {
        if (is_string($routes) && is_file($routes)) {
            $loaded = require $routes;
            if (is_array($loaded)) {
                $this->addMany($loaded);
            }
            return;
        }

        if (is_array($routes)) {
            $this->addMany($routes);
        }
    }

    private static function compile(string $path): string
    {
        $pattern = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}/',
            static function (array $m): string {
                $name = $m[1];
                $constraint = $m[2] ?? '[^/]+';
                self::$parameterNames[$name] = $constraint;

                return '(?P<' . $name . '>' . $constraint . ')';
            },
            $path
        );

        return '#^' . $pattern . '$#';
    }

    /**
     * @return array<string,mixed>|null
     */
    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            $pathMatched = true;

            if ($route['method'] !== $method && !($route['method'] === 'GET' && $method === 'HEAD')) {
                continue;
            }

            $params = [];

            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            $route['params'] = $params;

            return $route;
        }

        if ($pathMatched) {
            throw new HttpException(405, 'Method not allowed.');
        }

        return null;
    }

    /**
     * Build a URL for a named route.
     *
     * @param array<string,scalar> $params
     */
    public static function url(string $name, array $params = []): string
    {
        $router = app('router');

        if ($router === null || !isset($router->named[$name])) {
            return '/' . ltrim($name, '/');
        }

        $route = $router->routes[$router->named[$name]];
        $path = $route['path'];
        $used = [];

        foreach ($params as $key => $value) {
            $before = $path;
            $path = str_replace('{' . $key . '}', rawurlencode((string) $value), $path);
            $path = preg_replace('/\{' . preg_quote((string) $key, '/') . ':[^}]+\}/', rawurlencode((string) $value), $path);
            if ($path !== $before) {
                $used[$key] = true;
            }
        }

        // Remove unfilled placeholders.
        $path = preg_replace('/\{[^}]+\}/', '', $path);

        // Append any parameters that are not part of the route path as a query string.
        $query = array_diff_key($params, $used);
        if ($query !== []) {
            $path .= (str_contains($path, '?') ? '&' : '?') . http_build_query($query);
        }

        return $path === '' ? '/' : $path;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        return $this->routes;
    }

    public function has(string $name): bool
    {
        return isset($this->named[$name]);
    }
}
