<?php

declare(strict_types=1);

return [
    'default' => env('DB_CONNECTION', 'mysql'),

    'connections' => [
        'mysql' => [
            'driver'    => 'mysql',
            'host'      => env('DB_HOST', '127.0.0.1'),
            'port'      => (int) env('DB_PORT', 3306),
            'database'  => env('DB_DATABASE', 'it_lab_inspection'),
            'username'  => env('DB_USERNAME', 'root'),
            'password'  => (string) env('DB_PASSWORD', ''),
            'charset'   => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            // All timestamps are stored in UTC; the application converts for display.
            'timezone'  => '+00:00',
            'options'   => [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ],
        ],
    ],

    // Test database (separate schema; never the production one).
    'testing' => [
        'database' => env('DB_TEST_DATABASE', 'it_lab_inspection_test'),
        'username' => env('DB_TEST_USERNAME', env('DB_USERNAME', 'root')),
        'password' => (string) env('DB_TEST_PASSWORD', env('DB_PASSWORD', '')),
    ],
];
