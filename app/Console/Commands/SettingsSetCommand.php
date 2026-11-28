<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;
use App\Services\SettingService;

final class SettingsSetCommand extends Command
{
    public function name(): string
    {
        return 'settings:set';
    }

    public function description(): string
    {
        return 'Set a system setting value (--key=... --value=...)';
    }

    public function handle(array $options, Console $console): int
    {
        $key = $this->requireOption($options, 'key', $console, 'php bin/console settings:set --key=general.timezone --value=Asia/Karachi');

        if ($key === null) {
            return 1;
        }

        if (!array_key_exists('value', $options)) {
            $console->error('The --value option is required.');

            return 1;
        }

        $value = (string) $options['value'];

        if (!SettingService::repository()->exists($key)) {
            $console->error('Unknown setting: ' . $key . '. Use "settings:list" to see the available keys.');

            return 1;
        }

        $type = 'string';

        if ($value === 'true' || $value === 'false') {
            $value = $value === 'true' ? '1' : '0';
            $type = 'bool';
        } elseif (preg_match('/^-?\d+$/', $value) === 1) {
            $type = 'int';
        }

        SettingService::repository()->set($key, $value, $type, null);

        $console->success('Setting updated: ' . $key . ' = ' . $value);

        return 0;
    }
}
