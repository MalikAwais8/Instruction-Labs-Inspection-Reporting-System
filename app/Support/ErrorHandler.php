<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Uncaught exception handling.
 *
 * - Production: generic error page, details written to the log only.
 * - Local/debug: details shown to help development, never in production.
 * - Database errors are logged with a reference id but no SQL internals.
 */
final class ErrorHandler
{
    public static function handle(\Throwable $e): void
    {
        $reference = bin2hex(random_bytes(4));

        self::log($e, $reference);

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, sprintf("[%s] %s: %s in %s:%d\n", $reference, get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));

            return;
        }

        $status = $e instanceof HttpException ? $e->getStatusCode() : 500;

        $debug = (bool) Config::get('app.debug', false) && Config::get('app.env') !== 'production';

        if (class_exists(View::class)) {
            try {
                $html = View::render('errors/generic', [
                    'status'      => $status,
                    'reference'   => $reference,
                    'message'     => $debug ? $e->getMessage() : null,
                    'trace'       => $debug ? $e->getTraceAsString() : null,
                ], 'layouts/blank');

                http_response_code($status);
                header('Content-Type: text/html; charset=utf-8');
                echo $html;

                return;
            } catch (\Throwable $inner) {
                // fall through to the plain response
            }
        }

        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Error ' . $status . '. Reference: ' . $reference;
    }

    public static function log(\Throwable $e, string $reference = ''): void
    {
        $reference = $reference ?: bin2hex(random_bytes(4));

        $directory = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : sys_get_temp_dir();

        if (!is_dir($directory)) {
            @mkdir($directory, 0770, true);
        }

        $file = $directory . '/app-' . date('Y-m') . '.log';

        $context = [
            'reference' => $reference,
            'exception' => get_class($e),
            'message'    => $e->getMessage(),
            'file'       => $e->getFile(),
            'line'       => $e->getLine(),
            'uri'        => $_SERVER['REQUEST_URI'] ?? (PHP_SAPI === 'cli' ? 'cli' : ''),
            'ip'         => $_SERVER['REMOTE_ADDR'] ?? '',
            'time'       => gmdate('c'),
        ];

        $line = '[' . $context['time'] . '] [' . $reference . '] '
            . $context['exception'] . ': ' . $context['message']
            . ' in ' . $context['file'] . ':' . $context['line']
            . ' uri=' . $context['uri']
            . ' ip=' . $context['ip'];

        @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
