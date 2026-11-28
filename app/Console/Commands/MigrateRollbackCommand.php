<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;
use App\Support\Migrator;

final class MigrateRollbackCommand extends Command
{
    public function name(): string
    {
        return 'migrate:rollback';
    }

    public function description(): string
    {
        return 'Roll back the last migration batch (or N steps)';
    }

    public function handle(array $options, Console $console): int
    {
        $steps = (int) ($options['steps'] ?? 1);

        if ($steps < 1) {
            $console->error('The --steps option must be a positive integer.');

            return 1;
        }

        $rolledBack = Migrator::rollback($steps, static function (string $message) use ($console): void {
            $console->line($message);
        });

        if ($rolledBack === []) {
            $console->info('Nothing to roll back.');

            return 0;
        }

        $console->success('Rolled back ' . count($rolledBack) . ' migration(s).');

        return 0;
    }
}
