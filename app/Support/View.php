<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Plain PHP template renderer.
 *
 * A view is a PHP file under app/Views returning markup through output
 * buffering. The layout receives $content (the rendered view) plus the data.
 */
final class View
{
    /** @var array<string,mixed> */
    private static array $shared = [];

    /** @var array<string,string> */
    private static array $sections = [];

    public static function share(string $key, $value): void
    {
        self::$shared[$key] = $value;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function render(string $template, array $data = [], string $layout = 'layouts/app'): string
    {
        $content = self::capture($template, $data);

        if ($layout === '') {
            return $content;
        }

        return self::capture($layout, array_merge($data, [
            'content' => $content,
            'sections' => self::$sections,
        ]));
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function partial(string $template, array $data = []): string
    {
        return self::capture($template, $data);
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function capture(string $template, array $data): string
    {
        $file = APP_PATH . '/Views/' . str_replace('.', '/', $template) . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException('View template not found: ' . $template);
        }

        $level = ob_get_level();
        ob_start();

        try {
            (function (string $__file, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__file;
            })($file, array_merge(self::$shared, $data));
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $e;
        }

        return (string) ob_get_clean();
    }

    public static function section(string $name, string $content): void
    {
        self::$sections[$name] = $content;
    }
}
