<?php

declare(strict_types=1);

use App\Console\Command;
use App\Console\Console;
use App\Support\Env;

final class KeyGenerateCommand extends Command
{
    public function name(): string
    {
        return 'key:generate';
    }

    public function description(): string
    {
        return 'Generate an application key and write it to .env';
    }

    public function handle(array $options, Console $console): int
    {
        $key = bin2hex(random_bytes(32));
        $envPath = BASE_PATH . '/.env';

        if (!is_file($envPath)) {
            $console->error('.env file not found at ' . $envPath);

            return 1;
        }

        $content = (string) file_get_contents($envPath);

        if (preg_match('/^APP_KEY=(.*)$/m', $content, $match)) {
            $current = trim($match[1]);
            if ($current !== '' && $this->flag($options, 'force') === false) {
                $console->warn('APP_KEY already set. Use --force to overwrite.');

                return 0;
            }
            $replacement = "APP_KEY={$key}";
            $content = preg_replace('/^APP_KEY=.*$/m', $replacement, $content);
        } else {
            $content .= PHP_EOL . "APP_KEY={$key}" . PHP_EOL;
        }

        if (file_put_contents($envPath, $content) === false) {
            $console->error('Failed to write ' . $envPath);

            return 1;
        }

        putenv('APP_KEY=' . $key);
        $_ENV['APP_KEY'] = $key;

        $console->success('Application key generated and saved to .env.');

        return 0;
    }
}
