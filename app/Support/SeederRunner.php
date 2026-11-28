<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Runs the seeders in database/seeders.
 *
 * The order below respects the dependencies between seeders: permissions must
 * exist before roles can reference them, and roles must exist before the
 * first account can be created.
 */
final class SeederRunner
{
    /**
     * Ordered list of seeder names.
     *
     * @var array<int,string>
     */
    public const ORDER = [
        'PermissionSeeder',
        'RoleSeeder',
        'SettingSeeder',
        'ChecklistSeeder',
        'OwnerSeeder',
    ];

    /**
     * @return array<string,string> seeder name => absolute path
     */
    public static function files(): array
    {
        $directory = DATABASE_PATH . '/seeders';

        if (!is_dir($directory)) {
            return [];
        }

        $files = glob($directory . '/*.php') ?: [];
        $result = [];

        foreach ($files as $file) {
            $result[basename($file, '.php')] = $file;
        }

        return $result;
    }

    /**
     * Run the seeders.
     *
     * @param array<int,string> $only restrict the run to these seeder names
     * @param callable|null $log
     * @return array<string,string> seeder name => message
     */
    public static function run(array $only = [], ?callable $log = null): array
    {
        $files = self::files();
        $results = [];

        foreach (self::ORDER as $name) {
            if ($only !== [] && !in_array($name, $only, true)) {
                continue;
            }

            $path = $files[$name] ?? null;

            if ($path === null) {
                continue;
            }

            $seeder = require $path;

            if (!$seeder instanceof Seeder) {
                throw new \RuntimeException('Seeder "' . $name . '" must return a Seeder instance.');
            }

            $seeder->run();

            $results[$name] = 'done';

            if ($log !== null) {
                $log('Seeded: ' . $name);
            }
        }

        return $results;
    }
}
