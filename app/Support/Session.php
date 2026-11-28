<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Session handling with secure cookie flags, idle/absolute timeouts and
 * regeneration. Session files live in storage/sessions (outside the document root).
 */
final class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || PHP_SAPI === 'cli') {
            return;
        }

        $savePath = defined('STORAGE_PATH') ? STORAGE_PATH . '/sessions' : sys_get_temp_dir();

        if (!is_dir($savePath)) {
            @mkdir($savePath, 0770, true);
        }

        if (is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        if (PHP_VERSION_ID < 80400) {
            @ini_set('session.sid_length', '48');
            @ini_set('session.sid_bits_per_character', '5');
        }

        $request = Request::capture();
        $secure = (bool) Config::get('security.session_cookie_secure', false) || $request->isSecure();

        session_name((string) Config::get('security.session_name', 'itlab_session'));

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => (string) Config::get('security.session_samesite', 'Lax'),
        ]);

        session_start();

        self::$started = true;
    }

    public static function isStarted(): bool
    {
        return self::$started;
    }

    /**
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * @param mixed $value
     */
    public static function put(string $key, $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /**
     * @param mixed $value
     */
    public static function flash(string $key, $value): void
    {
        $_SESSION['_flash']['new'][$key] = $value;
    }

    /**
     * @return mixed
     */
    public static function getFlash(string $key, $default = null)
    {
        $value = $_SESSION['_flash']['old'][$key] ?? $default;
        unset($_SESSION['_flash']['old'][$key]);

        return $value;
    }

    public static function ageFlash(): void
    {
        $_SESSION['_flash']['old'] = $_SESSION['_flash']['new'] ?? [];
        unset($_SESSION['_flash']['new']);
    }

    public static function regenerate(): void
    {
        if (self::$started && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function invalidate(): void
    {
        if (!self::$started) {
            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }

        session_destroy();
        self::$started = false;
    }

    /**
     * Enforce idle and absolute timeouts.
     *
     * @return bool true when the session is still valid
     */
    public static function enforceTimeouts(): bool
    {
        if (!self::$started) {
            return true;
        }

        $now = time();
        $idleMinutes = (int) Config::get('security.session_idle_timeout', 30);
        $absoluteHours = (int) Config::get('security.session_absolute_timeout', 12);

        $lastActivity = (int) self::get('last_activity_at', 0);
        $createdAt = (int) self::get('created_at', $now);

        if ($lastActivity > 0 && $idleMinutes > 0 && ($now - $lastActivity) > $idleMinutes * 60) {
            return false;
        }

        if ($absoluteHours > 0 && ($now - $createdAt) > $absoluteHours * 3600) {
            return false;
        }

        self::put('last_activity_at', $now);

        return true;
    }

    public static function markLogin(int $userId): void
    {
        self::regenerate();
        self::put('user_id', $userId);
        self::put('created_at', time());
        self::put('last_activity_at', time());
        self::put('reauth_at', time());
    }

    public static function userId(): ?int
    {
        $id = self::get('user_id');

        return $id === null ? null : (int) $id;
    }

    public static function isAuthenticated(): bool
    {
        return self::userId() !== null;
    }

    /**
     * True when the password was confirmed within the re-authentication window.
     */
    public static function reauthenticatedRecently(): bool
    {
        $at = (int) self::get('reauth_at', 0);
        $window = (int) Config::get('security.reauth_window_minutes', 10);

        if ($at === 0 || $window <= 0) {
            return false;
        }

        return (time() - $at) <= $window * 60;
    }

    public static function markReauthenticated(): void
    {
        self::put('reauth_at', time());
    }

    /**
     * @param array<string,mixed> $pending
     */
    public static function setPendingReauth(array $pending): void
    {
        self::put('reauth_pending', $pending);
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function pendingReauth(): ?array
    {
        $pending = self::get('reauth_pending');

        return is_array($pending) ? $pending : null;
    }

    public static function clearPendingReauth(): void
    {
        self::forget('reauth_pending');
    }
}
