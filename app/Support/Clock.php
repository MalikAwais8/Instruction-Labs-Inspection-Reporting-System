<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Single source of truth for time handling.
 *
 * Every timestamp is stored in UTC. Display conversion happens here, using the
 * configured university timezone (system setting "general.timezone", falling
 * back to config app.timezone).
 */
final class Clock
{
    private static ?string $timezoneOverride = null;

    public static function setTimezone(?string $timezone): void
    {
        self::$timezoneOverride = $timezone;
    }

    public static function timezone(): string
    {
        $timezone = self::$timezoneOverride;

        if ($timezone === null) {
            $timezone = (string) Config::get('app.timezone', 'Asia/Karachi');
        }

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Asia/Karachi';
    }

    /** Current time in UTC. */
    public static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public static function nowLocal(): \DateTimeImmutable
    {
        return self::now()->setTimezone(new \DateTimeZone(self::timezone()));
    }

    /** Convert any UTC date/time into the university timezone. */
    public static function toLocal(?\DateTimeInterface $utc): ?\DateTimeImmutable
    {
        if ($utc === null) {
            return null;
        }

        $value = $utc instanceof \DateTimeImmutable
            ? $utc
            : \DateTimeImmutable::createFromInterface($utc);

        return $value->setTimezone(new \DateTimeZone(self::timezone()));
    }

    public static function format(?\DateTimeInterface $dateTime, string $format = 'Y-m-d H:i'): string
    {
        $local = self::toLocal($dateTime);

        return $local ? $local->format($format) : '';
    }

    public static function formatDate(?\DateTimeInterface $dateTime, string $format = 'Y-m-d'): string
    {
        return self::format($dateTime, $format);
    }

    /** Parse a local date/time string (e.g. "2026-01-05 09:00") into UTC. */
    public static function localToUtc(string $value, ?string $timezone = null): \DateTimeImmutable
    {
        $timezone = $timezone ?? self::timezone();
        $local = new \DateTimeImmutable($value, new \DateTimeZone($timezone));

        return $local->setTimezone(new \DateTimeZone('UTC'));
    }

    public static function toDatabase(?\DateTimeInterface $dateTime): ?string
    {
        if ($dateTime === null) {
            return null;
        }

        $value = $dateTime instanceof \DateTimeImmutable
            ? $dateTime
            : \DateTimeImmutable::createFromInterface($dateTime);

        return $value->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }
}
