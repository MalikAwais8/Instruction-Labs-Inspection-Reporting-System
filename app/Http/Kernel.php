<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Middleware\AuthMiddleware;
use App\Http\Middleware\CsrfMiddleware;
use App\Http\Middleware\ForcePasswordChangeMiddleware;
use App\Http\Middleware\GuestMiddleware;
use App\Http\Middleware\MiddlewareInterface;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\ReauthMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\StartSessionMiddleware;
use App\Support\Container;
use App\Support\ErrorHandler;
use App\Support\HttpException;
use App\Support\Request;
use App\Support\Response;
use App\Support\Router;
use App\Support\View;

/**
 * HTTP kernel: routing, middleware pipeline and error handling.
 */
final class Kernel
{
    /** Middleware applied to every request, in order. */
    private const GLOBAL_MIDDLEWARE = [
        StartSessionMiddleware::class,
        SecurityHeadersMiddleware::class,
    ];

    /** Middleware referenced by name in the route definitions. */
    private const NAMED_MIDDLEWARE = [
        'session'    => StartSessionMiddleware::class,
        'security'   => SecurityHeadersMiddleware::class,
        'csrf'       => CsrfMiddleware::class,
        'auth'       => AuthMiddleware::class,
        'guest'      => GuestMiddleware::class,
        'permission' => PermissionMiddleware::class,
        'reauth'     => ReauthMiddleware::class,
        'password'   => ForcePasswordChangeMiddleware::class,
    ];

    private Router $router;

    public function __construct(?Router $router = null)
    {
        $this->router = $router ?? new Router();
        Container::set('router', $this->router);
    }

    /**
     * Load the route table.
     */
    public function loadRoutes(string $file): void
    {
        $routes = require $file;

        if (!is_array($routes)) {
            throw new \RuntimeException('The route file must return an array of route definitions.');
        }

        $this->router->addMany($routes);
    }

    public function handle(Request $request): Response
    {
        try {
            $route = $this->router->match($request->method(), $request->path());

            if ($route === null) {
                throw new HttpException(404, 'The requested page could not be found.');
            }

            Container::set('route', $route);
            View::share('current_route', (string) ($route['name'] ?? ''));
            View::share('current_path', $request->path());

            $request = $request->withRouteParams($route['params'] ?? []);

            $middleware = array_merge(self::GLOBAL_MIDDLEWARE, $this->resolveMiddleware($route));

            $response = $this->runPipeline($request, $middleware, function (Request $request) use ($route): Response {
                return $this->dispatch($route, $request);
            });

            return $response;
        } catch (HttpException $e) {
            return $this->renderHttpException($e);
        } catch (\Throwable $e) {
            ErrorHandler::log($e);

            $status = 500;

            return Response::html(
                View::render('errors/generic', [
                    'status'    => $status,
                    'reference' => bin2hex(random_bytes(4)),
                    'message'   => (bool) config('app.debug', false) ? $e->getMessage() : null,
                    'trace'     => (bool) config('app.debug', false) ? $e->getTraceAsString() : null,
                ], 'layouts/blank'),
                $status
            );
        }
    }

    /**
     * @param array<string,mixed> $route
     * @return array<int,string>
     */
    private function resolveMiddleware(array $route): array
    {
        $resolved = [];
        $names = (array) ($route['middleware'] ?? []);

        foreach ($names as $name) {
            $name = (string) $name;

            if (isset(self::NAMED_MIDDLEWARE[$name])) {
                $resolved[] = self::NAMED_MIDDLEWARE[$name];
                continue;
            }

            if (class_exists($name)) {
                $resolved[] = $name;
            }
        }

        // Authenticated routes always honour a forced password change.
        if (in_array('auth', $names, true) && !in_array(ForcePasswordChangeMiddleware::class, $resolved, true)) {
            $resolved[] = ForcePasswordChangeMiddleware::class;
        }

        return $resolved;
    }

    /**
     * @param array<int,string> $middleware
     * @param callable(Request):Response $destination
     */
    private function runPipeline(Request $request, array $middleware, callable $destination): Response
    {
        $next = $destination;

        foreach (array_reverse($middleware) as $class) {
            $current = $next;

            $next = static function (Request $request) use ($class, $current): Response {
                /** @var MiddlewareInterface $instance */
                $instance = new $class();

                return $instance->handle($request, $current);
            };
        }

        return $next($request);
    }

    /**
     * @param array<string,mixed> $route
     */
    private function dispatch(array $route, Request $request): Response
    {
        $action = $route['action'] ?? null;

        if (!is_array($action) || count($action) < 2) {
            throw new HttpException(500, 'The route does not define a valid controller action.');
        }

        [$class, $method] = $action;

        if (!class_exists($class)) {
            throw new HttpException(500, 'The controller ' . $class . ' does not exist.');
        }

        /** @var Controller $controller */
        $controller = new $class();
        $controller->setContext($request, $route['params'] ?? []);

        if (!method_exists($controller, $method)) {
            throw new HttpException(500, 'The controller action ' . $method . ' does not exist.');
        }

        $response = $controller->{$method}();

        if (!$response instanceof Response) {
            throw new HttpException(500, 'The controller action must return a response.');
        }

        return $response;
    }

    private function renderHttpException(HttpException $e): Response
    {
        $status = $e->getStatusCode();

        if ($status >= 500) {
            ErrorHandler::log($e);
        }

        $view = 'errors/generic';
        $data = ['status' => $status, 'message' => $e->getMessage()];

        if ($status === 404) {
            $view = 'errors/not-found';
        } elseif ($status === 403) {
            $view = 'errors/forbidden';
        } elseif ($status === 419) {
            $view = 'errors/csrf';
        }

        $layout = $status === 403 ? 'layouts/app' : 'layouts/blank';

        return Response::html(View::render($view, $data, $layout), $status);
    }
}
