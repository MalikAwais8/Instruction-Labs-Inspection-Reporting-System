<?php

declare(strict_types=1);



use App\Console\Command;
use App\Console\Console;
use App\Services\OwnerService;
use App\Support\Database;
use App\Support\Env;

final class AdminCreateCommand extends Command
{
    public function name(): string
    {
        return 'admin:create';
    }

    public function description(): string
    {
        return 'Create the initial system owner interactively';
    }

    public function handle(array $options, Console $console): int
    {
        if (!Database::isConnected()) {
            $console->error('Cannot connect to the database. Check your .env configuration.');

            return 1;
        }

        $email = $this->option($options, 'email');
        $name = $this->option($options, 'name');
        $password = $this->option($options, 'password');

        if ($email === null || $email === '') {
            $email = OwnerService::DEFAULT_EMAIL;
        }

        if ($name === null || $name === '') {
            $name = (string) Env::get('OWNER_NAME', 'System Administrator');
        }

        $result = OwnerService::ensureOwner($email, $name, $password);

        if (!$result['created']) {
            $console->warn($result['message']);

            return 0;
        }

        $console->success($result['message']);

        if ($result['password'] !== null) {
            $console->line('');
            $console->warn('Temporary password (shown once):');
            $console->line($result['password']);
            $console->line('');
            $console->info('Sign in and change the password at the first login.');
        }

        return 0;
    }
}
