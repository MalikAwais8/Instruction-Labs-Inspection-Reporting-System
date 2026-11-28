<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;
use App\Services\UserService;

final class AdminResetPasswordCommand extends Command
{
    public function name(): string
    {
        return 'admin:reset-password';
    }

    public function description(): string
    {
        return 'Reset a user password and generate a temporary one';
    }

    public function handle(array $options, Console $console): int
    {
        $email = $this->requireOption($options, 'email', $console, 'php bin/console admin:reset-password --email=user@cust.edu.pk');

        if ($email === null) {
            return 1;
        }

        $users = new App\Models\UserRepository();
        $user = $users->findByEmail($email);

        if ($user === null) {
            $console->error('User not found: ' . $email);

            return 1;
        }

        $result = UserService::resetPassword((int) $user['id'], null);

        if (!$result['success']) {
            $console->error($result['message']);

            return 1;
        }

        $console->success($result['message']);
        $console->line('Temporary password: ' . ($result['temporary_password'] ?? ''));

        return 0;
    }
}
