<?php

declare(strict_types=1);



use App\Console\Command;
use App\Console\Console;
use App\Support\SeederRunner;

final class DbSeedCommand extends Command
{
    public function name(): string
    {
        return 'db:seed';
    }

    public function description(): string
    {
        return 'Run the database seeders';
    }

    public function handle(array $options, Console $console): int
    {
        $only = [];
        $class = $this->option($options, 'class');

        if ($class !== null && $class !== '') {
            $only[] = $class;
        }

        $results = SeederRunner::run($only, static function (string $message) use ($console): void {
            $console->line($message);
        });

        if ($results === []) {
            $console->warn('No seeders were executed.');

            return 0;
        }

        $console->success('Seeded ' . count($results) . ' seeder(s).');

        return 0;
    }
}
