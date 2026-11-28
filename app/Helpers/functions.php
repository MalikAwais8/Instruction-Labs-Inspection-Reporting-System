<?php

declare(strict_types=1);

/**
 * Global helper functions (loaded by Composer "files" autoload, or directly
 * by app/bootstrap.php when Composer is not installed).
 */

use App\Services\SettingService;
use App\Services\UserVisibilityService;
use App\Support\Config;
use App\Support\Container;
use App\Support\Csrf;
use App\Support\Env;
use App\Support\Router;

if (!function_exists('env')) {
    /**
     * @param mixed $default
     * @return mixed
     */
    function env(string $key, $default = null)
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('config')) {
    /**
     * @param mixed $default
     * @return mixed
     */
    function config(string $key, $default = null)
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('app')) {
    /**
     * Resolve a shared service from the container.
     *
     * @return mixed|null
     */
    function app(string $key = '')
    {
        if ($key === '') {
            return null;
        }

        return Container::get($key);
    }
}

if (!function_exists('e')) {
    /**
     * Escape output for HTML context.
     */
    function e($value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            $value = implode(', ', array_map('strval', $value));
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    /**
     * Public asset URL with cache busting.
     */
    function asset(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        $file = PUBLIC_PATH . $path;
        $version = is_file($file) ? (string) filemtime($file) : (string) config('app.version', '1');

        return \App\Support\Request::url($path) . '?v=' . $version;
    }
}

if (!function_exists('route')) {
    /**
     * URL for a named route.
     *
     * @param array<string,scalar> $params
     */
    function route(string $name, array $params = []): string
    {
        return \App\Support\Request::url(Router::url($name, $params));
    }
}

if (!function_exists('pagination')) {
    /**
     * Render the shared pagination control.
     *
     * @param string $baseUrl  Optional base URL, including any existing query string.
     * @param string $label    Accessible label for the page navigation.
     * @param string $queryKey Page query key, for screens with multiple lists.
     */
    function pagination(\App\Support\Paginator $paginator, string $baseUrl = '', string $label = 'Pagination pages', string $queryKey = 'page'): string
    {
        $view = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2))
            . '/app/Views/partials/pagination.php';

        ob_start();
        include $view;

        return (string) ob_get_clean();
    }
}

if (!function_exists('can')) {
    /**
     * Does the signed-in user hold a permission?
     */
    function can(string $permission): bool
    {
        return \App\Services\PermissionService::has(
            \App\Services\PermissionService::currentUser(),
            $permission
        );
    }
}

if (!function_exists('can_any')) {
    /**
     * Does the signed-in user hold at least one of the given permissions?
     *
     * @param array<int,string> $permissions
     */
    function can_any(array $permissions): bool
    {
        return \App\Services\PermissionService::canAny(
            \App\Services\PermissionService::currentUser(),
            $permissions
        );
    }
}

if (!function_exists('leadership_identity')) {
    /**
     * Leadership identity for Director IT and Vice Chancellor.
     *
     * These are separate built-in roles. The general visibility service remains
     * the single source of truth for which role an account holds.
     *
     * @param array<string,mixed>|int|null $user
     * @return array<string,mixed>
     */
    function leadership_identity($user = null): array
    {
        static $cache = [];

        $userId = is_array($user) ? (int) ($user['id'] ?? 0) : (int) $user;
        if ($userId <= 0) {
            return [];
        }

        if (!array_key_exists($userId, $cache)) {
            $classification = (new UserVisibilityService())->classification($userId);
            $cache[$userId] = is_array($classification) ? $classification : [];
        }

        return $cache[$userId];
    }
}

if (!function_exists('is_leadership_viewer')) {
    /**
     * True for Director IT and Vice Chancellor accounts.
     *
     * @param array<string,mixed>|int|null $user
     */
    function is_leadership_viewer($user = null): bool
    {
        return in_array(
            (string) (leadership_identity($user)['role'] ?? ''),
            ['director_it', 'vice_chancellor'],
            true
        );
    }
}

if (!function_exists('is_vice_chancellor')) {
    /**
     * @param array<string,mixed>|int|null $user
     */
    function is_vice_chancellor($user = null): bool
    {
        return (string) (leadership_identity($user)['role'] ?? '') === 'vice_chancellor';
    }
}

if (!function_exists('leadership_identity_label')) {
    /**
     * The single identity label shown on a leadership profile.
     *
     * @param array<string,mixed>|int|null $user
     */
    function leadership_identity_label($user = null): string
    {
        if (!is_leadership_viewer($user)) {
            return '';
        }

        return is_vice_chancellor($user) ? 'Vice Chancellor' : 'Director IT';
    }
}

if (!function_exists('phone_max_digits')) {
    /**
     * Maximum number of digits accepted in a phone number.
     *
     * Administrators change this limit from Settings. The cap of 30 matches
     * the users.phone column, while the default remains 11 digits.
     */
    function phone_max_digits(): int
    {
        try {
            $max = SettingService::int('general.phone_max_digits', 11);
        } catch (\Throwable $e) {
            $max = 11;
        }

        return max(1, min(30, $max));
    }
}

if (!function_exists('phone_digits_error')) {
    /**
     * @param mixed $value
     *
     * Return null when the value is an acceptable phone number, otherwise a
     * short, user-facing validation message.
     */
    function phone_digits_error($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $phone = trim((string) $value);
        $max = phone_max_digits();

        if (preg_match('/^\d+$/', $phone) !== 1) {
            return 'Phone number may contain digits only.';
        }

        if (strlen($phone) > $max) {
            return 'Phone number may not be longer than ' . $max . ' digits.';
        }

        return null;
    }
}

if (!function_exists('csrf_field')) {    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('setting')) {
    /**
     * Read a system setting (falls back to the given default).
     *
     * @param mixed $default
     * @return mixed
     */
    function setting(string $key, $default = null)
    {
        try {
            return SettingService::get($key, $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }
}

if (!function_exists('branding_css_vars')) {
    /**
     * CSS custom properties for the admin-controlled logo appearance.
     */
    function branding_css_vars(): string
    {
        try {
            $size = SettingService::int('general.brand_logo_size', 48);
            $radius = SettingService::int('general.brand_logo_radius', 14);
        } catch (\Throwable $e) {
            $size = 48;
            $radius = 14;
        }

        $size = max(24, min(96, $size));
        $radius = max(0, min(40, $radius));

        return '--il-logo-size: ' . $size . 'px; --il-logo-radius: ' . $radius . 'px;';
    }
}

if (!function_exists('old')) {
    /**
     * Repopulate a form field after a validation failure.
     *
     * @param mixed $default
     * @return mixed
     */
    function old(string $key, $default = '')
    {
        return \App\Support\Session::getFlash('_old_' . $key, $default);
    }
}

if (!function_exists('old_input')) {
    /**
     * @return array<string,mixed>
     */
    function old_input(): array
    {
        $old = \App\Support\Session::getFlash('_old_input', []);

        return is_array($old) ? $old : [];
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime($value, string $format = 'Y-m-d H:i'): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_string($value)) {
            try {
                $value = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            } catch (\Throwable $e) {
                return '';
            }
        }

        if (!$value instanceof \DateTimeInterface) {
            return '';
        }

        return \App\Support\Clock::format($value, $format);
    }
}

if (!function_exists('format_date')) {
    function format_date($value, string $format = 'Y-m-d'): string
    {
        return format_datetime($value, $format);
    }
}

if (!function_exists('status_badge')) {
    /**
     * Consistent status badge markup.
     */
    function status_badge(string $status, ?string $label = null): string
    {
        $map = [
            'pending'                => 'secondary',
            'submitted'              => 'success',
            'pass'                   => 'success',
            'fail'                   => 'danger',
            'partial'                => 'warning',
            'overdue'                => 'warning',
            'missed'                 => 'danger',
            'reinspection_required'  => 'info',
            'active'                 => 'success',
            'inactive'               => 'secondary',
            'suspended'              => 'warning',
            'deactivated'            => 'secondary',
            'pending_activation'     => 'info',
            'reported'               => 'info',
            'under_review'           => 'info',
            'in_progress'            => 'warning',
            'resolved'               => 'success',
            'closed'                 => 'secondary',
            'low'                    => 'success',
            'medium'                 => 'info',
            'high'                   => 'warning',
            'critical'               => 'danger',
            'open'                   => 'info',
            'closed_period'          => 'secondary',
            'draft'                  => 'secondary',
            'retired'                => 'secondary',
            'revoked'                => 'danger',
            'expired'                => 'secondary',
        ];

        $variant = $map[strtolower($status)] ?? 'secondary';
        $text = $label ?? ucwords(str_replace('_', ' ', $status));

        return '<span class="badge bg-' . $variant . ' status-badge status-' . e(strtolower($status)) . '">' . e($text) . '</span>';
    }
}

if (!function_exists('submitted_late_badge')) {
    /**
     * Badge for a result that was filed after its slot's due time. The
     * requirement status becomes "submitted" after filing, so this preserves
     * the overdue clue on the inspection itself.
     */
    function submitted_late_badge($flag): string
    {
        return (int) $flag === 1
            ? '<span class="badge bg-warning text-dark ms-1" title="Submitted after the slot due time">Overdue</span>'
            : '';
    }
}

if (!function_exists('initials')) {
    function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $letters !== '' ? $letters : '?';
    }
}

if (!function_exists('icon')) {
    /**
     * Inline SVG icon (CSP-safe, no external font/icon CDN).
     *
     * @param array<string,string> $attrs
     */
    function icon(string $name, array $attrs = []): string
    {
        $paths = [
            'microscope'   => '<path d="M14.5 2a.75.75 0 0 1-.75.75H13v7.26l-3.16-3.16a3 3 0 0 0-4.24 0L3.7 13A3 3 0 0 0 8 17.24V21h2.75a.75.75 0 0 1 0 1.5H5a1 1 0 0 1-1-1v-3.76a4.5 4.5 0 0 1 1.3-3.19l3.15-3.15a1.5 1.5 0 0 1 2.12 0L12 9.41V2.75A.75.75 0 0 1 12.75 2h1a.75.75 0 0 1 .75.75zM7.5 12.09 5.91 10.5A1.5 1.5 0 0 0 3.76 12.6l2.24 2.24a1.5 1.5 0 0 0 2.12 0l.97-.97-1.59-1.78zM14 4.5a2 2 0 1 0-4 0 2 2 0 0 0 4 0z"/>',
            'menu'         => '<path d="M2 3.75A.75.75 0 0 1 2.75 3h10.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 3.75zm0 4A.75.75 0 0 1 2.75 7h10.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 7.75zm0 4A.75.75 0 0 1 2.75 11h10.5a.75.75 0 0 1 0 1.5H2.75a.75.75 0 0 1-.75-.75z"/>',
            'clipboard'    => '<path d="M8 2a1 1 0 0 0-1 1h6a1 1 0 0 0-1-1H8zM5 4a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1h1.5A1.5 1.5 0 0 1 16 6.5v13a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 4 19.5v-13A1.5 1.5 0 0 1 5.5 5H7V4zm2 1h6v1H9V5zm-3 3.5v12h10v-12H6zm2 3h6v1.5H8V11.5zm0 3h6V16H8v-1.5z"/>',
            'shield'       => '<path d="M8 1a.75.75 0 0 1 .75.75v1.5c0 .35-.1.68-.27.96A6.5 6.5 0 0 0 4.6 8.5v3A2.5 2.5 0 0 0 7 14h6a2.5 2.5 0 0 0 2.5-2.5v-3a6.5 6.5 0 0 0-3.88-4.29c-.17-.28-.27-.61-.27-.96v-1.5A.75.75 0 0 1 12 1H8zm5.6 8.04A5 5 0 0 1 13 9v3a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V9a5 5 0 0 1-.6-.96A5 5 0 0 1 9 5.25V3h2v2.25A5 5 0 0 1 13.6 9.04zM8.75 8.5a.75.75 0 0 1 1.5 0v2a.75.75 0 0 1-1.5 0v-2z"/>',
            'lock'         => '<path d="M5 7a3 3 0 0 1 6 0v1H5V7zm7 0v1a3 3 0 0 1-6 0V7h6zM4 9h8a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-8a1 1 0 0 1 1-1zm1 2v6h6v-6H5zm3 1.5a.75.75 0 0 1 1.5 0v1.5a.75.75 0 0 1-1.5 0V12.5z"/>',
            'key'          => '<path d="M10.5 1a4.5 4.5 0 0 0-4.4 3.55L3.3 14.44A1.5 1.5 0 0 0 4.75 16H7v-2h2v-2h2l1.05-1.05A4.5 4.5 0 1 0 10.5 1zm2 4a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3z"/>',
            'eye'          => '<path d="M8 3c-3.5 0-6.4 2.1-7.7 5a1 1 0 0 0 0 1C1.6 12.3 4.5 15 8 15s6.4-2.7 7.7-6a1 1 0 0 0 0-1C14.4 5.1 11.5 3 8 3zm0 10.5A4.5 4.5 0 1 1 8 4.5a4.5 4.5 0 0 1 0 9zm0-7A2.5 2.5 0 1 0 8 11a2.5 2.5 0 0 0 0-4.5z"/>',
            'eye-slash'    => '<path d="M2.05 3.05a.75.75 0 0 1 0 1.06C3.6 5.7 5.6 6.9 8 6.9c.7 0 1.36-.12 1.97-.33l-.9.9A3.5 3.5 0 0 0 8 10.5c0 .42.1.82.27 1.17l-1.44 1.44A6.46 6.46 0 0 1 1.34 4.11a.75.75 0 0 1 .71-.96zM8 3C4.5 3 1.6 5.7.33 9a1 1 0 0 0 0 1C1.6 13.3 4.5 16 8 16c1.42 0 2.72-.45 3.85-1.2l3.1 3.1a.75.75 0 1 1-1.06 1.06L2.05 3.05a.75.75 0 0 1 1.06 0l-.06-.06zM8 13.5c-2.2 0-4.07-1.35-5-3.25.66-1.2 1.7-2.2 3-2.88l-.98.98a2 2 0 0 0 2.9 2.9l.98-.98c.68 1.3 1.68 2.34 2.88 3-.9 1.9-2.8 3.25-5 3.25z"/>',
            'arrow-right'  => '<path d="M2.75 8a.75.75 0 0 1 .75-.75h8.69L8.22 4.78a.75.75 0 1 1 1.06-1.06l4.5 4.5a.75.75 0 0 1 0 1.06l-4.5 4.5a.75.75 0 1 1-1.06-1.06l3.97-3.97H3.5A.75.75 0 0 1 2.75 8z"/>',
            'people'       => '<path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm-6 8.5A4.5 4.5 0 0 1 6.5 12h3a4.5 4.5 0 0 1 4.5 4.5v.5a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1v-.5zM14 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zm.5 2c.55 0 1.07.08 1.56.22A4 4 0 0 1 17 14.5v.5a1 1 0 0 1-1 1h-3.5a3 3 0 0 1-.5-.04A4.98 4.98 0 0 0 12 14.5v-.5a4 4 0 0 1 2.5-3.72V10z"/>',
            'journal'      => '<path d="M4 2a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h9.5a.75.75 0 0 0 0-1.5H14a.5.5 0 0 1 0-1h1.5a.75.75 0 0 0 0-1.5H14a.5.5 0 0 1 0-1h2a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H4zm0 1.5h12v13H4v-13zM6 6v1.5h6V6H6zm0 3v1.5h6V9H6zm0 3v1.5h4V12H6z"/>',
            'sliders'      => '<path d="M4 3a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v1.5a2.5 2.5 0 0 0 4.5 1.5V3a1 1 0 1 1 2 0v2.2a3 3 0 0 1-1.5 2.58V16a3 3 0 0 1-3 3H9.5a1 1 0 0 1 0-2H11a1 1 0 0 0 1-1v-6.22a3 3 0 0 1-1.5-2.58V3a1 1 0 0 1-1-1H5a1 1 0 0 1-1 1v5.2a3 3 0 0 1-2 0V3zm2 9.5h1.5a1 1 0 0 1 0 2H6a1 1 0 1 1 0-2z"/>',
            'building'     => '<path d="M3 2a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v2h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1h-6v-3h-2v3H4a1 1 0 0 1-1-1V2zm2 1v3h2V3H5zm4 0v3h2V3H9zM5 8v2h2V8H5zm4 0v2h2V8H9zm-4 3v2h2v-2H5zm4 0v2h2v-2H9zm4-2v6h2v-6h-2zM5 13v1.5h2V13H5z"/>',
            'flask'        => '<path d="M6 2a.75.75 0 0 1 .75.75v4.69l-3.4 6.8A2.75 2.75 0 0 0 5.9 17.5h6.2a2.75 2.75 0 0 0 2.55-3.26l-3.4-6.8V2.75A.75.75 0 0 1 12 2H6zm1.5 5.9V3.5h3v5.4l2.86 5.72a1.25 1.25 0 0 1-1.16 1.53H5.9a1.25 1.25 0 0 1-1.16-1.53L7.5 7.9zM8 10a.75.75 0 0 0-1.5 0v1.5a.75.75 0 0 0 1.5 0V10zm3 2a.75.75 0 0 0-1.5 0v1a.75.75 0 0 0 1.5 0v-1z"/>',
            'desktop'      => '<path d="M2.75 2A.75.75 0 0 0 2 2.75v8.5c0 .414.336.75.75.75h3.5v1.5h-1.25a.75.75 0 0 0 0 1.5h5.5a.75.75 0 0 0 0-1.5h-1.25v-1.5h3.5a.75.75 0 0 0 .75-.75v-8.5A.75.75 0 0 0 13.25 2h-10.5zm.75 1.5h9.5v7h-9.5v-7zM7 11h2v1.5H7V11z"/>',
            'calendar'     => '<path d="M5 4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v1h1.5A1.5 1.5 0 0 1 15 6.5v11a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 3 17.5v-11A1.5 1.5 0 0 1 4.5 5H6V4zm1 1h6V4H6v1zm-1 3v9.5h10V8H5zm2 2h2v2H7v-2zm3 0h2v2h-2v-2z"/>',
            'check-square' => '<path d="M4 2a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8.41a1 1 0 0 0-.29-.7l-3.41-3.42A1 1 0 0 0 11.58 4H4V2zm9 6.41V14H4V4h7v3.5a.5.5 0 0 0 .5.5H13zm-9.7-1.7 1.4 1.4L7.4 6l1.4 1.4-3.1 3.1-2.8-2.8z"/>',
            'chart'        => '<path d="M2 2a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V2zm8 4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1h-2a1 1 0 0 1-1-1V6zm4 8V9a1 1 0 0 1 1-1h1a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1zM4 3v10h2V3H4zm8 5v6h2V8h-2zm4 2v4h1v-4h-1z"/>',
            'alert-tri'    => '<path d="M8.9 2.5a1.2 1.2 0 0 0-2.1 0L1.1 14a1.2 1.2 0 0 0 1.05 1.8h11.7A1.2 1.2 0 0 0 14.9 14L8.9 2.5zM7.25 6a.75.75 0 0 1 1.5 0v3.5a.75.75 0 0 1-1.5 0V6zm.75 5.5a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8z"/>',
            'download'     => '<path d="M7.75 2a.75.75 0 0 1 .75.75v6.19l2.22-2.22a.75.75 0 1 1 1.06 1.06l-3.5 3.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 0 1 1.06-1.06l2.22 2.22V2.75A.75.75 0 0 1 7.75 2zM3 13.25a.75.75 0 0 1 .75.75v1h8.5v-1a.75.75 0 0 1 1.5 0v1.5a.75.75 0 0 1-.75.75h-10a.75.75 0 0 1-.75-.75V14a.75.75 0 0 1 .75-.75z"/>',
            'upload'       => '<path d="M7.75 13.44V7.25l-2.22 2.22a.75.75 0 1 1-1.06-1.06l3.5-3.5a.75.75 0 0 1 1.06 0l3.5 3.5a.75.75 0 1 1-1.06 1.06l-2.22-2.22v6.19a.75.75 0 0 1-1.5 0zM3 3.75A.75.75 0 0 1 3.75 3h8.5a.75.75 0 0 1 0 1.5h-8.5A.75.75 0 0 1 3 3.75zM3.75 16h8.5a.75.75 0 0 1 0 1.5h-8.5a.75.75 0 0 1 0-1.5z"/>',
            'search'       => '<path d="M7 2a5 5 0 1 0 3.1 8.9l3 3a.75.75 0 1 0 1.06-1.06l-3-3A5 5 0 0 0 7 2zm-3.5 5a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0z"/>',
            'plus'         => '<path d="M8 3.5a.75.75 0 0 1 .75.75V7h2.75a.75.75 0 0 1 0 1.5H8.75v2.75a.75.75 0 0 1-1.5 0V8.5H4.5a.75.75 0 0 1 0-1.5h2.75V4.25A.75.75 0 0 1 8 3.5z"/>',
            'pencil'       => '<path d="M12.85 2.15a1.5 1.5 0 0 1 0 2.12l-8.5 8.5a1.5 1.5 0 0 1-.75.4l-3 .8a.75.75 0 0 1-.92-.92l.8-3a1.5 1.5 0 0 1 .4-.75l8.5-8.5a1.5 1.5 0 0 1 2.12 0zM4.7 12.28l-.5 1.92 1.92-.5 7.78-7.78-1.42-1.42-7.78 7.78zM3 15.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 0 1.5h-3A.75.75 0 0 1 3 15.5z"/>',
            'trash'        => '<path d="M6 3a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1h2.5a.75.75 0 0 1 0 1.5H14v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4.5H2.5a.75.75 0 0 1 0-1.5H6zm1 1.5h4V3H7v1.5zM5.5 5.5v10a.5.5 0 0 0 .5.5h6a.5.5 0 0 0 .5-.5v-10h-7zm2 2a.75.75 0 0 1 .75.75v5a.75.75 0 0 1-1.5 0v-5A.75.75 0 0 1 7.5 7.5zm3 0a.75.75 0 0 1 .75.75v5a.75.75 0 0 1-1.5 0v-5A.75.75 0 0 1 10.5 7.5z"/>',
            'check'        => '<path d="M13.78 4.22a.75.75 0 0 1 0 1.06l-7 7a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06L6.25 10.44l6.47-6.47a.75.75 0 0 1 1.06 0z"/>',
            'x'            => '<path d="M4.28 3.22a.75.75 0 0 0-1.06 1.06L6.94 8l-3.72 3.72a.75.75 0 1 0 1.06 1.06L8 9.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L9.06 8l3.72-3.72a.75.75 0 0 0-1.06-1.06L8 6.94 4.28 3.22z"/>',
            'chev-up'      => '<path d="M7.47 4.97a.75.75 0 0 1 1.06 0l4 4a.75.75 0 0 1-1.06 1.06L8 6.56l-3.47 3.47a.75.75 0 0 1-1.06-1.06l4-4z"/>',
            'chev-down'    => '<path d="M7.47 11.03a.75.75 0 0 1 1.06 0l4 4a.75.75 0 0 1-1.06 1.06L8 12.56l-3.47 3.47a.75.75 0 0 1-1.06-1.06l4-4z"/>',
            'image'        => '<path d="M4 2a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H4zm0 1.5h10a.5.5 0 0 1 .5.5v7.38l-3.2-3.2a1.5 1.5 0 0 0-2.12 0L5.5 13.44 4.86 12.8a1.5 1.5 0 0 0-2.12 0L2.5 12.94V4a.5.5 0 0 1 .5-.5zm-.5 11 2.5-2.5.94.94a.75.75 0 0 0 1.06 0l4.62-4.62 2.5 2.5V14H3.5v-.5zM11 6a1.25 1.25 0 1 0 0-2.5A1.25 1.25 0 0 0 11 6z"/>',
            'user-grad'    => '<path d="M8 6a2.75 2.75 0 1 0 0-5.5A2.75 2.75 0 0 0 8 6zm-4.5 12a4.5 4.5 0 0 1 9 0v.5a1 1 0 0 1-1 1h-7a1 1 0 0 1-1-1v-.5zM12.6 5.6 8 3.2 3.4 5.6a.75.75 0 0 0 0 1.37L8 9.4l4.6-2.42a.75.75 0 0 0 0-1.38zM2.5 7.5 8 10.5l2.17-1.16L8 8.18 4.83 9.34 2.5 7.5z"/>',
        ];

        $path = $paths[$name] ?? $paths['check-square'];

        $attributes = 'viewBox="0 0 16 16" aria-hidden="true" focusable="false"';

        foreach ($attrs as $attribute => $value) {
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9-]*$/', $attribute)) {
                continue;
            }

            $attributes .= ' ' . $attribute . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
        }

        return '<svg ' . $attributes . '>' . $path . '</svg>';
    }
}

if (!function_exists('normalize_report_date')) {
    /**
     * Convert a report date field to the stored ISO form.
     *
     * Report screens display dd/mm/yyyy, while existing shares and exports
     * already store Y-m-d. Both forms are accepted so older snapshots keep
     * working and copied URLs cannot change their meaning.
     *
     * @param mixed $value
     */
    function normalize_report_date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone('UTC'));
            $errors = \DateTimeImmutable::getLastErrors();

            if ($date !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format($format) === $value
            ) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }
}

if (!function_exists('report_date_display')) {
    /**
     * Display a stored report date in the university's dd/mm/yyyy form.
     *
     * @param mixed $value
     */
    function report_date_display($value): string
    {
        $iso = normalize_report_date($value);

        return $iso === null
            ? trim((string) $value)
            : (new \DateTimeImmutable($iso, new \DateTimeZone('UTC')))->format('d/m/Y');
    }
}

if (!function_exists('report_date_field')) {
    /**
     * A dd/mm/yyyy text field with a native calendar picker attached.
     *
     * The text input is the submitted field so typed dates work without
     * JavaScript. The transparent date input sits over the calendar icon and
     * only copies the chosen ISO date into the visible field.
     *
     * @param mixed $value
     */
    function report_date_field(string $name, $value, string $label): string
    {
        $visible = report_date_display($value);
        $iso = normalize_report_date($value) ?? '';
        $labelText = e($label);

        return '<div class="report-date-field" data-report-date>'
            . '<input type="text" class="form-control report-date-display" id="report-date-' . e($name) . '"'
            . ' name="' . e($name) . '" value="' . e($visible) . '" placeholder="dd/mm/yyyy" inputmode="numeric"'
            . ' autocomplete="off" maxlength="10"'
            . ' aria-label="' . $labelText . ' date (dd/mm/yyyy)" data-report-date-text>'
            . '<span class="report-date-calendar" aria-hidden="true">' . icon('calendar') . '</span>'
            . '<input type="date" class="report-date-picker" value="' . e($iso) . '"'
            . ' aria-label="Choose ' . $labelText . ' from calendar" data-report-date-picker>'
            . '</div>';
    }
}

if (!function_exists('report_export_query')) {
    /**
     * Build a CSV/PDF export query string without leaking report filters.
     *
     * Filter values live in the signed-in user's session. A shared report may
     * expose its share id so the server can load that snapshot; dates are
     * never placed in the URL.
     *
     * @param array<string,mixed> $filters
     */
    function report_export_query(string $type, array $filters = []): string
    {
        $query = ['type' => $type];
        $shareId = (int) ($filters['share_id'] ?? 0);
        if ($shareId > 0) {
            $query['share_id'] = $shareId;
        }

        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
