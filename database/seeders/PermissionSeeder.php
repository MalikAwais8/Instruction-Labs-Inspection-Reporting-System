<?php

declare(strict_types=1);

use App\Models\PermissionRepository;
use App\Support\Config;
use App\Support\Seeder;

/**
 * Mirrors config/permissions.php into the permissions table.
 *
 * The configuration file stays the single source of truth; the table is only
 * a queryable projection of it.
 */
return new class extends Seeder {
    public function run(): void
    {
        $registry = Config::get('permissions', []);

        if (!is_array($registry) || $registry === []) {
            throw new RuntimeException('config/permissions.php is empty - the permission registry is missing.');
        }

        $repository = new PermissionRepository();
        $written = $repository->syncFromRegistry($registry);

        if ($written === 0) {
            throw new RuntimeException('No permissions were written to the registry table.');
        }
    }
};
