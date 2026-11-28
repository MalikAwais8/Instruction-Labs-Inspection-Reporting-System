<?php

declare(strict_types=1);



use App\Console\Command;
use App\Console\Console;
use App\Support\Migrator;

final class MigrateCommand extends Command
{
    public function name(): string
    {
        return 'migrate';
    }

    public function description(): string
    {
        return 'Apply pending database migrations';
    }

    public function handle(array $options, Console $console): int
    {
        $applied = Migrator::migrate(static function (string $message) use ($console): void {
            $console->line($message);
        });

        if ($applied === []) {
            return 0;
        }

        $console->success('Applied ' . count($applied) . ' migration(s).');

        return 0;
    }
}
