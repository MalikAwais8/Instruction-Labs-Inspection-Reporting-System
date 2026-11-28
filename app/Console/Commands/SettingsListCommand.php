<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;
use App\Services\SettingService;

final class SettingsListCommand extends Command
{
    public function name(): string
    {
        return 'settings:list';
    }

    public function description(): string
    {
        return 'List all system settings';
    }

    public function handle(array $options, Console $console): int
    {
        $rows = [];
        $group = $this->option($options, 'group');

        foreach (SettingService::repository()->grouped() as $setting) {
            if ($group !== null && $group !== '' && (string) $setting['category'] !== $group) {
                continue;
            }

            $value = (string) ($setting['setting_value'] ?? '');

            if ((int) ($setting['is_sensitive'] ?? 0) === 1 && $value !== '') {
                $value = '********';
            }

            $rows[] = [
                (string) $setting['setting_key'],
                $value,
                (string) ($setting['value_type'] ?? 'string'),
                (string) ($setting['category'] ?? ''),
            ];
        }

        if ($rows === []) {
            $console->info('No settings found.');

            return 0;
        }

        $console->table($rows, ['key', 'value', 'type', 'group']);

        return 0;
    }
}
