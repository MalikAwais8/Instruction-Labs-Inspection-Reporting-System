<?php

declare(strict_types=1);

/**
 * Application configuration.
 *
 * Values come from the environment (.env / real env vars). Nothing here may
 * contain a domain name, an absolute server path or a secret.
 */

return [
    'name'       => env('APP_NAME', 'University IT Lab Inspection & Reporting System'),
    'short_name' => env('APP_SHORT_NAME', 'IT Lab Inspection'),
    'env'        => env('APP_ENV', 'production'),
    'debug'      => App\Support\Env::bool('APP_DEBUG', false),
    'url'        => rtrim((string) env('APP_URL', 'http://localhost'), '/'),
    'key'        => (string) env('APP_KEY', ''),
    'version'    => env('APP_VERSION', '0.1.0'),

    // Default timezone until an administrator changes it in system_settings.
    'timezone'   => env('APP_TIMEZONE', 'Asia/Karachi'),

    // University operating hours (24-hour, in each schedule's timezone).
    // Used as the default window for inspection slots.
    'business_hours' => [
        'opens' => '07:30',
        'due'   => '21:00',
    ],

    // Reference number formats (prefix-year-sequence).
    'references' => [
        'inspection' => ['prefix' => 'INS', 'padding' => 5],
        'damage'     => ['prefix' => 'DMG', 'padding' => 5],
        'report'     => ['prefix' => 'RPT', 'padding' => 5],
    ],

    'paths' => [
        'base'    => defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__),
        'app'     => defined('APP_PATH') ? APP_PATH : dirname(__DIR__) . '/app',
        'config'  => defined('CONFIG_PATH') ? CONFIG_PATH : dirname(__DIR__) . '/config',
        'database'=> defined('DATABASE_PATH') ? DATABASE_PATH : dirname(__DIR__) . '/database',
        'public'  => defined('PUBLIC_PATH') ? PUBLIC_PATH : dirname(__DIR__) . '/public',
        'storage' => defined('STORAGE_PATH') ? STORAGE_PATH : dirname(__DIR__) . '/storage',
    ],

    // Baseline runtime compatibility check (production should be 8.2+).
    'min_php_version' => '8.0.0',
    'recommended_php_version' => '8.2.0',
];
