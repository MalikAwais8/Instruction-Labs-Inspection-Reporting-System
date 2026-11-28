<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Http\Kernel;
use App\Support\Container;
use App\Support\ErrorHandler;
use App\Support\Request;
use App\Support\Router;

// Show every timestamp in the university's configured timezone, not UTC.
try {
    \App\Services\SettingService::bootClock();
} catch (\Throwable $e) {
    // Settings may be unavailable during installation; the config default applies.
}

// Requirement statuses must advance on time, not only when someone opens a
// particular report. This stays cheap because rows are updated only on change.
\App\Services\SchedulingService::refreshRequirementStatuses();

$request = Request::capture();
$router = new Router();

// Load web routes.
$routesFile = BASE_PATH . '/routes/web.php';

if (is_file($routesFile)) {
    $routes = require $routesFile;
    $router->load($routes);
}

// Dispatch through the kernel and send the response.
$kernel = new Kernel($router);
Container::set('kernel', $kernel);

try {
    $response = $kernel->handle($request);
} catch (Throwable $e) {
    $response = null;

    ErrorHandler::handle($e);
}

if ($response instanceof App\Support\Response) {
    $response->send();
}
