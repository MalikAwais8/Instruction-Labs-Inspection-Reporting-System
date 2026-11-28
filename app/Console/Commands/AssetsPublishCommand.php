<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;

final class AssetsPublishCommand extends Command
{
    public function name(): string
    {
        return 'assets:publish';
    }

    public function description(): string
    {
        return 'Copy vendor front-end assets into public/assets/vendor';
    }

    public function handle(array $options, Console $console): int
    {
        $map = [
            'vendor/twbs/bootstrap/dist/css/bootstrap.min.css' => 'assets/vendor/bootstrap/css/bootstrap.min.css',
            'vendor/twbs/bootstrap/dist/css/bootstrap.min.css.map' => 'assets/vendor/bootstrap/css/bootstrap.min.css.map',
            'vendor/twbs/bootstrap/dist/js/bootstrap.bundle.min.js' => 'assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
            'vendor/twbs/bootstrap/dist/js/bootstrap.bundle.min.js.map' => 'assets/vendor/bootstrap/js/bootstrap.bundle.min.js.map',
        ];

        $published = 0;
        $missing = 0;

        foreach ($map as $source => $target) {
            $sourcePath = BASE_PATH . '/' . $source;
            $targetPath = PUBLIC_PATH . '/' . $target;

            if (!is_file($sourcePath)) {
                $missing++;
                $console->warn('Missing source: ' . $source);
                continue;
            }

            $directory = dirname($targetPath);

            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                $console->error('Cannot create directory: ' . $directory);

                return 1;
            }

            if (!copy($sourcePath, $targetPath)) {
                $console->error('Cannot copy ' . $source . ' to ' . $target);

                return 1;
            }

            $published++;
        }

        $console->success('Published ' . $published . ' asset(s).');

        if ($missing > 0) {
            $console->warn($missing . ' source file(s) were not found - run "composer install" first.');
        }

        return 0;
    }
}
