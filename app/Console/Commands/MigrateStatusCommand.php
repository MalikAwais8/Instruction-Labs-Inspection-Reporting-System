<?php

declare(strict_types=1);



use App\Console\Command;
use App\Console\Console;
use App\Support\Migrator;

final class MigrateStatusCommand extends Command
{
    public function name(): string
    {
        return 'migrate:status';
    }

    public function description(): string
    {
        return 'Show the status of each migration';
    }

    public function handle(array $options, Console $console): int
    {
        $status = Migrator::status();
        $rows = [];

        foreach ($status as $row) {
            $rows[] = [
                $row['migration'],
                $row['applied'] ? 'Y' : 'N',
                $row['batch'] !== null ? (string) $row['batch'] : '-',
                $row['applied_at'] ?? '-',
                $row['duration_ms'] !== null ? (string) $row['duration_ms'] . ' ms' : '-',
            ];
        }

        $console->table($rows, ['Migration', 'Applied', 'Batch', 'Applied at', 'Duration']);

        return 0;
    }
}
