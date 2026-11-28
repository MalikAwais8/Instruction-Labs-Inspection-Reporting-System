<?php

declare(strict_types=1);



use App\Console\Command;
use App\Console\Console;
use App\Support\Database;
use App\Support\Migrator;

final class InstallCommand extends Command
{
    public function name(): string
    {
        return 'install';
    }

    public function description(): string
    {
        return 'Run migrations and seed the database';
    }

    public function handle(array $options, Console $console): int
    {
        if (!Database::isConnected()) {
            $console->error('Cannot connect to the database. Check your .env configuration.');

            return 1;
        }

        $console->info('Running migrations...');
        Migrator::migrate(static function (string $message) use ($console): void {
            $console->line($message);
        });

        $console->info('Running seeders...');
        \App\Support\SeederRunner::run([], static function (string $message) use ($console): void {
            $console->line($message);
        });

        $console->success('Installation complete.');

        return 0;
    }
}
