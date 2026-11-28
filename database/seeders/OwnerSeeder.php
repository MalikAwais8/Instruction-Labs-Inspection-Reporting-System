<?php

declare(strict_types=1);

use App\Services\OwnerService;
use App\Support\Env;
use App\Support\Seeder;

/**
 * The initial system owner.
 *
 * The account is only created when OWNER_EMAIL and OWNER_PASSWORD are present
 * in the environment; otherwise use "php bin/console admin:create" which prints
 * a temporary password to the terminal.
 */
return new class extends Seeder {
    public function run(): void
    {
        $email = Env::get('OWNER_EMAIL');
        $password = Env::get('OWNER_PASSWORD');

        if ($email === null || $password === null) {
            // Nothing to do - the owner is created interactively by the console.
            return;
        }

        OwnerService::ensureOwner(
            $email,
            (string) Env::get('OWNER_NAME', 'System Administrator'),
            $password
        );
    }
};
