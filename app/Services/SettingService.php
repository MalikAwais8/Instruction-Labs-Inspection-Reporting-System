<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SettingRepository;
use App\Support\Clock;
use App\Support\Config;

/**
 * System settings with an in-request cache.
 */
final class SettingService
{
    /** Administrator-managed version shown in the footer and admin screens. */
    public const APP_VERSION_KEY = 'general.app_version';

    private static ?array $cache = null;

    private static ?SettingRepository $repository = null;

    public static function repository(): SettingRepository
    {
        if (self::$repository === null) {
            self::$repository = new SettingRepository();
        }

        return self::$repository;
    }

    /**
     * @return array<string,string>
     */
    public static function all(): array
    {
        if (self::$cache === null) {
            try {
                self::$cache = self::repository()->all();
            } catch (\Throwable $e) {
                self::$cache = [];
            }
        }

        return self::$cache;
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        $all = self::all();

        if (!array_key_exists($key, $all)) {
            return $default;
        }

        $value = $all[$key];

        // Interpret common typed settings.
        if ($value === '1' || $value === '0') {
            $known = ['general.timezone' => false, 'inspection.damage_required_on_fail' => false];

            if (!isset($known[$key])) {
                // Numeric strings stay strings unless the setting is a known boolean.
                return $value;
            }
        }

        return $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        return in_array((string) $value, ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @param mixed $value
     */
    public static function set(string $key, $value, ?int $actorId = null): void
    {
        $type = 'string';

        if (is_bool($value)) {
            $type = 'bool';
        } elseif (is_int($value)) {
            $type = 'int';
        } elseif (is_array($value)) {
            $type = 'json';
        }

        self::repository()->set($key, $value, $type, $actorId);

        self::$cache = null;
    }

    /**
     * @param array<string,mixed> $values
     */
    public static function setMany(array $values, ?int $actorId = null): void
    {
        self::repository()->upsertMany($values, $actorId);
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** University timezone (falls back to the environment default). */
    public static function timezone(): string
    {
        $timezone = (string) self::get('general.timezone', Config::get('app.timezone', 'Asia/Karachi'));

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Asia/Karachi';
    }

    /**
     * Domains allowed to hold an account (internal university policy).
     *
     * @return array<int,string>
     */
    public static function allowedEmailDomains(): array
    {
        $configured = self::get('general.allowed_email_domains', null);

        if (is_string($configured) && trim($configured) !== '') {
            $domains = array_values(array_filter(array_map('trim', explode(',', $configured))));
        } else {
            $domains = (array) Config::get('security.allowed_email_domains', ['cust.edu.pk']);
        }

        $domains = array_values(array_unique(array_map(
            static fn ($domain): string => strtolower(trim((string) $domain)),
            $domains
        )));

        return array_values(array_filter($domains));
    }

    public static function isAllowedEmailDomain(string $email): bool
    {
        $domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        $allowed = self::allowedEmailDomains();

        return $domain !== '' && in_array($domain, $allowed, true);
    }

    public static function universityName(): string
    {
        return (string) self::get('general.university_name', 'The University');
    }

    public static function systemName(): string
    {
        return (string) self::get('general.system_name', config('app.name', 'IT Lab Inspection & Reporting System'));
    }

    public static function shortName(): string
    {
        return (string) self::get('general.short_name', config('app.short_name', 'IT Lab Inspection'));
    }

    /**
     * Version label maintained by a system administrator in Settings.
     *
     * The environment value is a fallback only, so a deployment keeps showing
     * a sensible version until the administrator sets the live one.
     */
    public static function appVersion(): string
    {
        $version = trim((string) self::get(self::APP_VERSION_KEY, ''));

        if ($version !== '') {
            return $version;
        }

        return trim((string) Config::get('app.version', '0.1.0'));
    }

    public static function bootClock(): void
    {
        Clock::setTimezone(self::timezone());
    }
}
