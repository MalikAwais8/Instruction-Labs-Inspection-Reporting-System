<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Configuration container with dot notation access.
 */
final class Config
{
    /** @var array<string,mixed> */
    private static array $items = [];

    public static function load(string $configPath): void
    {
        foreach (glob(rtrim($configPath, '/\\') . '/*.php') ?: [] as $file) {
            $key = basename($file, '.php');
            $values = require $file;

            if (is_array($values)) {
                self::$items[$key] = $values;
            }
        }
    }

    /**
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        if (array_key_exists($key, self::$items)) {
            return self::$items[$key];
        }

        $segments = explode('.', $key);
        $current = self::$items;

        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * @param mixed $value
     */
    public static function set(string $key, $value): void
    {
        $segments = explode('.', $key);
        $current = &self::$items;

        foreach ($segments as $i => $segment) {
            if ($i === count($segments) - 1) {
                $current[$segment] = $value;
                break;
            }

            if (!isset($current[$segment]) || !is_array($current[$segment])) {
                $current[$segment] = [];
            }

            $current = &$current[$segment];
        }
    }

    /**
     * @return array<string,mixed>
     */
    public static function all(): array
    {
        return self::$items;
    }
}
