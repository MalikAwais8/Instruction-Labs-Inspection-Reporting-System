<?php

declare(strict_types=1);

namespace App\Console;

/**
 * Base class for console commands.
 */
abstract class Command
{
    /**
     * The command name used on the command line (e.g. "db:seed").
     */
    abstract public function name(): string;

    /**
     * One-line description shown by "php bin/console list".
     */
    abstract public function description(): string;

    /**
     * Execute the command.
     *
     * @param array<string,string|bool> $options
     */
    abstract public function handle(array $options, Console $console): int;

    protected function option(array $options, string $key, ?string $default = null): ?string
    {
        $value = $options[$key] ?? null;

        if ($value === null || $value === true) {
            return $default;
        }

        return (string) $value;
    }

    protected function flag(array $options, string $key): bool
    {
        return !empty($options[$key]);
    }

    /**
     * Return the option value or null after printing an error.
     *
     * @param array<string,string|bool> $options
     */
    protected function requireOption(array $options, string $key, Console $console, string $usage): ?string
    {
        $value = $this->option($options, $key);

        if ($value === null || $value === '') {
            $console->error('The --' . $key . ' option is required. Example: ' . $usage);

            return null;
        }

        return $value;
    }
}
