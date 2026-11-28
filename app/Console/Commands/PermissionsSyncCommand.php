<?php

declare(strict_types=1);



use App\Console\Command;
use App\Console\Console;
use App\Models\PermissionRepository;
use App\Support\Config;

final class PermissionsSyncCommand extends Command
{
    public function name(): string
    {
        return 'permissions:sync';
    }

    public function description(): string
    {
        return 'Synchronise config/permissions.php into the permissions table';
    }

    public function handle(array $options, Console $console): int
    {
        $registry = Config::get('permissions', []);

        if (!is_array($registry) || $registry === []) {
            $console->error('config/permissions.php is empty or missing.');

            return 1;
        }

        $repository = new PermissionRepository();
        $written = $repository->syncFromRegistry($registry);

        $console->success('Synchronized ' . $written . ' permission(s).');

        return 0;
    }
}
