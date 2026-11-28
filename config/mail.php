<?php

declare(strict_types=1);

/**
 * Mail is OPTIONAL. When mail.enabled = false the application never attempts
 * to send mail: password resets are handled by an administrator and report
 * sharing uses an authenticated link plus a downloadable artefact.
 */

return [
    'enabled'      => App\Support\Env::bool('MAIL_ENABLED', false),
    'host'         => env('MAIL_HOST', ''),
    'port'         => (int) env('MAIL_PORT', 587),
    'encryption'   => env('MAIL_ENCRYPTION', 'tls'),
    'username'     => env('MAIL_USERNAME', ''),
    'password'     => (string) env('MAIL_PASSWORD', ''),
    'timeout'      => 15,
    'from_address' => env('MAIL_FROM_ADDRESS', ''),
    'from_name'    => env('MAIL_FROM_NAME', 'IT Lab Inspection System'),
];
