<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Administrator-controlled presentation settings for PDF reports.
 *
 * PDF reports deliberately do not reuse the glowing web logo: a separate
 * monogram and a compact, toggleable filter line are configured here.
 */
final class PdfSettings
{
    public const MONOGRAM_KEY = 'report.pdf_monogram';

    public const MONOGRAM_SIZE_KEY = 'report.pdf_monogram_size';

    public const MONOGRAM_SIZE_MIN = 16;

    public const MONOGRAM_SIZE_MAX = 96;

    public const MONOGRAM_SIZE_DEFAULT = 36;

    private const BRANDING_DIRECTORY = 'branding';

    /**
     * Filter fields that may appear in the PDF filter line.
     *
     * @var array<string,array{key:string,field:string,label:string,description:string,default:bool}>
     */
    public const FILTERS = [
        'period' => [
            'key'         => 'report.pdf_filter_period',
            'field'       => 'pdf_filter_period',
            'label'       => 'Date range',
            'description' => 'Show the selected reporting period in words.',
            'default'     => true,
        ],
        'block' => [
            'key'         => 'report.pdf_filter_block',
            'field'       => 'pdf_filter_block',
            'label'       => 'Block',
            'description' => 'Show the selected block when a block filter is applied.',
            'default'     => false,
        ],
        'lab' => [
            'key'         => 'report.pdf_filter_lab',
            'field'       => 'pdf_filter_lab',
            'label'       => 'Lab',
            'description' => 'Show the selected lab when a lab filter is applied.',
            'default'     => false,
        ],
        'executive' => [
            'key'         => 'report.pdf_filter_executive',
            'field'       => 'pdf_filter_executive',
            'label'       => 'Executive',
            'description' => 'Show the selected executive when an executive filter is applied.',
            'default'     => false,
        ],
        'status' => [
            'key'         => 'report.pdf_filter_status',
            'field'       => 'pdf_filter_status',
            'label'       => 'Status',
            'description' => 'Show the selected status when a status filter is applied.',
            'default'     => false,
        ],
        'result' => [
            'key'         => 'report.pdf_filter_result',
            'field'       => 'pdf_filter_result',
            'label'       => 'Result',
            'description' => 'Show the selected result when a result filter is applied.',
            'default'     => false,
        ],
    ];

    public static function monogramFile(): string
    {
        return (string) SettingService::get(self::MONOGRAM_KEY, '');
    }

    public static function monogramSize(?int $value = null): int
    {
        $value ??= SettingService::int(self::MONOGRAM_SIZE_KEY, self::MONOGRAM_SIZE_DEFAULT);

        return max(self::MONOGRAM_SIZE_MIN, min(self::MONOGRAM_SIZE_MAX, $value));
    }

    /**
     * Display dimensions (in points) that keep the monogram's original aspect
     * ratio. The configured size is the target height; very wide images are
     * scaled down proportionally so they never dominate the page header.
     *
     * @return array{width:float,height:float}
     */
    public static function monogramDimensions(?string $file = null, ?int $size = null): array
    {
        $file ??= self::monogramFile();
        $size = self::monogramSize($size);
        $imageWidth = 1;
        $imageHeight = 1;

        if ($file !== '' && preg_match('/^[A-Za-z0-9._-]{1,120}\.(?:jpg|jpeg|png|webp)$/i', $file)) {
            $path = STORAGE_PATH . '/uploads/' . self::BRANDING_DIRECTORY . '/' . $file;

            if (is_file($path)) {
                $info = @getimagesize($path);
                if (is_array($info) && (int) ($info[0] ?? 0) > 0 && (int) ($info[1] ?? 0) > 0) {
                    $imageWidth = (int) $info[0];
                    $imageHeight = (int) $info[1];
                }
            }
        }

        $ratio = $imageWidth / $imageHeight;
        $height = (float) $size;
        $width = $height * $ratio;

        // Cap the width while preserving the ratio for very wide logos. The
        // ceiling keeps the image inside the printable page width; ordinary
        // logos retain the exact height the administrator selected.
        $maxWidth = min($height * 6, 420.0);
        if ($width > $maxWidth) {
            $width = $maxWidth;
            $height = $width / $ratio;
        }

        return [
            'width'  => round($width, 2),
            'height' => round($height, 2),
        ];
    }

    public static function filterEnabled(string $filter): bool
    {
        $definition = self::FILTERS[$filter] ?? null;

        if ($definition === null) {
            return false;
        }

        return SettingService::bool($definition['key'], $definition['default']);
    }

    /**
     * @return array<string,array{key:string,field:string,label:string,description:string,default:bool,enabled:bool}>
     */
    public static function filterDefinitions(): array
    {
        $definitions = [];

        foreach (self::FILTERS as $name => $definition) {
            $definitions[$name] = array_merge($definition, [
                'enabled' => self::filterEnabled($name),
            ]);
        }

        return $definitions;
    }
}
