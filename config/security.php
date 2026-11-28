<?php

declare(strict_types=1);

return [
    // Idle timeout (minutes) and absolute session lifetime (hours).
    'session_idle_timeout'   => (int) env('SESSION_IDLE_TIMEOUT', 30),
    'session_absolute_timeout' => (int) env('SESSION_ABSOLUTE_TIMEOUT', 12),
    'session_name'           => env('SESSION_NAME', 'itlab_session'),
    'session_cookie_secure'  => App\Support\Env::bool('SESSION_COOKIE_SECURE', false),
    'session_samesite'       => env('SESSION_SAMESITE', 'Lax'),

    // Login throttling.
    'login_max_attempts'     => (int) env('LOGIN_MAX_ATTEMPTS', 5),
    'login_lockout_minutes'  => (int) env('LOGIN_LOCKOUT_MINUTES', 15),
    'login_attempt_window'   => (int) env('LOGIN_ATTEMPT_WINDOW', 15),

    // Password policy.
    'password_min_length'       => (int) env('PASSWORD_MIN_LENGTH', 8),
    'password_require_uppercase' => true,
    'password_require_lowercase' => true,
    'password_require_number'    => true,
    'password_require_symbol'    => true,
    'password_max_length'       => 72, // bcrypt truncates beyond 72 bytes.
    'password_cost'             => (int) env('PASSWORD_COST', 12),

    // Highly sensitive administrative actions require a recent password re-entry.
    'reauth_window_minutes'  => (int) env('REAUTH_WINDOW', 10),

    'csrf_header_name'       => env('CSRF_HEADER_NAME', 'X-CSRF-Token'),
    'csrf_form_field'        => '_token',

    // Internal university e-mail domains allowed to hold an account.
    'allowed_email_domains'  => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ALLOWED_EMAIL_DOMAINS', 'cust.edu.pk'))
    ))),

    // Bootstrap / install.
    'install_lock_file'      => 'storage/install.lock',
];
