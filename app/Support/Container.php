<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Very small service container (singleton registry).
 */
final class Container
{
    /** @var array<string,mixed> */
    private static array $instances = [];

    /**
     * @param mixed $instance
     */
    public static function set(string $key, $instance): void
    {
        self::$instances[$key] = $instance;
    }

    /**
     * @return mixed|null
     */
    public static function get(string $key)
    {
        return self::$instances[$key] ?? null;
    }

    public static function has(string $key): bool
    {
        return isset(self::$instances[$key]);
    }

    public static function forget(string $key): void
    {
        unset(self::$instances[$key]);
    }
}
