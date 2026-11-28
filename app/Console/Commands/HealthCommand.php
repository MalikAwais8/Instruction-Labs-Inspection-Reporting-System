<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;
use App\Support\Config;
use App\Support\Database;
use App\Support\Migrator;

final class HealthCommand extends Command
{
    public function name(): string
    {
        return 'health';
    }

    public function description(): string
    {
        return 'Check PHP version, database, storage and migrations';
    }

    public function handle(array $options, Console $console): int
    {
        $checks = [];

        $minPhp = (string) Config::get('app.min_php_version', '8.0.0');
        $checks[] = ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, $minPhp, '>=')];

        $checks[] = ['.env file', is_file(BASE_PATH . '/.env') ? 'present' : 'missing', is_file(BASE_PATH . '/.env')];

        $checks[] = [
            'storage writable',
            STORAGE_PATH,
            is_dir(STORAGE_PATH) && is_writable(STORAGE_PATH),
        ];

        $checks[] = [
            'logs writable',
            STORAGE_PATH . '/logs',
            is_dir(STORAGE_PATH . '/logs') && is_writable(STORAGE_PATH . '/logs'),
        ];

        try {
            $version = Database::version();
            $checks[] = ['database', $version, true];
        } catch (\Throwable $e) {
            $checks[] = ['database', $e->getMessage(), false];
        }

        try {
            Migrator::ensureRepository();
            $pending = Migrator::pending();
            $checks[] = [
                'migrations',
                $pending === [] ? 'up to date' : count($pending) . ' pending',
                $pending === [],
            ];
        } catch (\Throwable $e) {
            $checks[] = ['migrations', $e->getMessage(), false];
        }

        $rows = [];
        $failed = 0;

        foreach ($checks as [$label, $detail, $ok]) {
            $rows[] = [$ok ? 'OK' : 'FAIL', $label, $detail];
            if (!$ok) {
                $failed++;
            }
        }

        $console->table($rows, ['status', 'check', 'detail']);

        if ($failed > 0) {
            $console->error($failed . ' check(s) failed.');

            return 1;
        }

        $console->success('All checks passed.');

        return 0;
    }
}
