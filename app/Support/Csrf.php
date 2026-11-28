<?php

declare(strict_types=1);

namespace App\Support;

/**
 * CSRF protection: one token per session, verified on every state-changing
 * request with hash_equals(). The token is rotated on login and logout.
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);

        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            Session::put(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public static function verify(?string $token): bool
    {
        if (!is_string($token) || $token === '') {
            return false;
        }

        $stored = Session::get(self::SESSION_KEY);

        if (!is_string($stored) || $stored === '') {
            return false;
        }

        return hash_equals($stored, $token);
    }

    public static function rotate(): void
    {
        Session::put(self::SESSION_KEY, bin2hex(random_bytes(32)));
    }

    /** Hidden form field for views. */
    public static function field(): string
    {
        return '<input type="hidden" name="' . htmlspecialchars((string) Config::get('security.csrf_form_field', '_token'), ENT_QUOTES, 'UTF-8')
            . '" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}
