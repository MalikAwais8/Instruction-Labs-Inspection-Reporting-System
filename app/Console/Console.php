<?php

declare(strict_types=1);

namespace App\Console;

/**
 * Minimal command line dispatcher.
 *
 * Commands are objects implementing {@see Command}. Options are passed as
 * "--name=value" or "--flag".
 */
final class Console
{
    /** @var array<string,Command> */
    private array $commands = [];

    /** @var resource */
    private $output;

    /**
     * @param resource|null $output
     */
    public function __construct($output = null)
    {
        $this->output = $output ?? STDOUT;
    }

    public function add(Command $command): void
    {
        $this->commands[$command->name()] = $command;
    }

    /**
     * @return array<string,Command>
     */
    public function commands(): array
    {
        return $this->commands;
    }

    /**
     * @param array<int,string> $argv
     */
    public function run(array $argv): int
    {
        $name = $argv[1] ?? 'list';
        $options = self::parseOptions(array_slice($argv, 2));

        if ($name === 'list' || $name === 'help' || $name === '--help' || $name === '-h') {
            $this->showHelp();

            return 0;
        }

        if (!isset($this->commands[$name])) {
            $this->error('Unknown command "' . $name . '".');
            $this->showHelp();

            return 1;
        }

        try {
            return $this->commands[$name]->handle($options, $this);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }

    /**
     * @param array<int,string> $arguments
     * @return array<string,string|bool>
     */
    public static function parseOptions(array $arguments): array
    {
        $options = [];

        foreach ($arguments as $argument) {
            if (strpos($argument, '--') !== 0) {
                continue;
            }

            $argument = substr($argument, 2);

            if ($argument === '') {
                continue;
            }

            if (strpos($argument, '=') !== false) {
                [$key, $value] = explode('=', $argument, 2);
                $options[$key] = $value;
                continue;
            }

            $options[$argument] = true;
        }

        return $options;
    }

    public function showHelp(): void
    {
        $this->line('University IT Lab Inspection & Reporting System — console');
        $this->line('');
        $this->line('Usage: php bin/console <command> [options]');
        $this->line('');
        $this->line('Available commands:');

        foreach ($this->commands as $name => $command) {
            $this->line('  ' . str_pad($name, 22) . $command->description());
        }

        $this->line('');
    }

    public function write(string $text): void
    {
        fwrite($this->output, $text);
    }

    public function line(string $text = ''): void
    {
        fwrite($this->output, $text . PHP_EOL);
    }

    public function info(string $text): void
    {
        $this->line('[i] ' . $text);
    }

    public function success(string $text): void
    {
        $this->line('[OK] ' . $text);
    }

    public function warn(string $text): void
    {
        $this->line('[!] ' . $text);
    }

    public function error(string $text): void
    {
        fwrite(STDERR, '[ERROR] ' . $text . PHP_EOL);
    }

    /**
     * Print a simple aligned table.
     *
     * @param array<int,array<int,string>> $rows
     * @param array<int,string> $headers
     */
    public function table(array $rows, array $headers = []): void
    {
        $widths = [];

        foreach ($headers as $index => $header) {
            $widths[$index] = mb_strlen($header);
        }

        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $length = mb_strlen((string) $value);

                $widths[$index] = max($widths[$index] ?? 0, $length);
            }
        }

        if ($headers !== []) {
            $this->line($this->renderRow($headers, $widths));
            $this->line($this->renderSeparator($widths));
        }

        foreach ($rows as $row) {
            $this->line($this->renderRow(array_values($row), $widths));
        }
    }

    /**
     * @param array<int,int> $widths
     */
    private function renderRow(array $cells, array $widths): string
    {
        $parts = [];

        foreach ($cells as $index => $value) {
            $parts[] = str_pad((string) $value, $widths[$index] ?? 0);
        }

        return rtrim(implode('  ', $parts));
    }

    /**
     * @param array<int,int> $widths
     */
    private function renderSeparator(array $widths): string
    {
        $parts = [];

        foreach ($widths as $width) {
            $parts[] = str_repeat('-', $width);
        }

        return implode('  ', $parts);
    }
}
