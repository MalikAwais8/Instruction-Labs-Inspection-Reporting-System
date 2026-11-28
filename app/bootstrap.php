<?php

declare(strict_types=1);

/**
 * Application bootstrap.
 *
 * Order of operations:
 *   1. paths + error handling
 *   2. environment (.env) and configuration
 *   3. autoloading
 *   4. storage directory preparation
 *
 * Both the HTTP entry point (public/index.php) and the CLI (bin/console) use this file.
 */

if (defined('APP_BOOTSTRAPPED')) {
    return;
}
define('APP_BOOTSTRAPPED', true);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('CONFIG_PATH', BASE_PATH . '/config');
define('DATABASE_PATH', BASE_PATH . '/database');
define('PUBLIC_PATH', BASE_PATH . '/public');
define('STORAGE_PATH', BASE_PATH . '/storage');

mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC'); // storage is UTC; display uses the university timezone

// ---------------------------------------------------------------- errors
$appEnv = getenv('APP_ENV') ?: 'production';
$appDebug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN);

ini_set('display_errors', $appDebug && $appEnv !== 'production' ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// ------------------------------------------------------------ autoloader
$composerAutoload = BASE_PATH . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    // Fallback PSR-4 autoloader so the application still runs before "composer install".
    spl_autoload_register(static function (string $class): void {
        $prefix = 'App\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = APP_PATH . '/' . $relative . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
    require_once APP_PATH . '/Helpers/functions.php';
}

if (!function_exists('env')) {
    require_once APP_PATH . '/Helpers/functions.php';
}

// ------------------------------------------------------------- env + config
App\Support\Env::load(BASE_PATH . '/.env');
App\Support\Config::load(CONFIG_PATH);

if (!App\Support\Config::get('app.key')) {
    // A stable fallback keeps CSRF/session helpers working; a real key is
    // generated with "php bin/console key:generate" and stored in .env.
    App\Support\Config::set('app.key', substr(hash('sha256', BASE_PATH . '|' . PHP_VERSION), 0, 64));
}

// The approved e-mail domains are stored as a system setting so they can be
// changed by the owner without touching the environment file.
App\Support\Validator::setDomainResolver(static function (): array {
    return App\Services\SettingService::allowedEmailDomains();
});

// ---------------------------------------------------------------- storage
foreach ([
    STORAGE_PATH,
    STORAGE_PATH . '/logs',
    STORAGE_PATH . '/sessions',
    STORAGE_PATH . '/cache',
    STORAGE_PATH . '/reports',
    STORAGE_PATH . '/uploads',
    STORAGE_PATH . '/backups',
] as $directory) {
    if (!is_dir($directory)) {
        @mkdir($directory, 0770, true);
    }
}

if (!is_dir(STORAGE_PATH . '/logs') || !is_writable(STORAGE_PATH . '/logs')) {
    // Logging is best effort; the error handler degrades to PHP's own log.
    ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');
} else {
    ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');
}

set_exception_handler(static function (Throwable $e): void {
    App\Support\ErrorHandler::handle($e);
});
