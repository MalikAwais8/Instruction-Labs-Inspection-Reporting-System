<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PdfSettings;
use App\Services\SettingService;
use App\Support\HttpException;
use App\Support\Response;

/**
 * Serves admin-uploaded branding media from private storage.
 */
final class MediaController extends Controller
{
    private const DIRECTORY = 'branding';

    /** Only these extensions may ever be served. */
    private const EXTENSIONS = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function background()
    {
        return $this->serve('general.login_background', (string) $this->param('file', ''));
    }

    public function logo()
    {
        return $this->serve('general.brand_logo', (string) $this->param('file', ''));
    }

    public function monogram()
    {
        return $this->serve(PdfSettings::MONOGRAM_KEY, (string) $this->param('file', ''));
    }

    private function serve(string $settingKey, string $requested): Response
    {
        // Strict allow-list: the name must be a plain file name with an image extension.
        if (!preg_match('/^[A-Za-z0-9._-]{1,120}\.(?:jpg|jpeg|png|webp)$/i', $requested)) {
            throw new HttpException(404, 'Not found.');
        }

        $active = (string) SettingService::get($settingKey, '');

        // Only the currently active file is served (stale files are unreachable).
        if ($active === '' || strcasecmp($active, $requested) !== 0) {
            throw new HttpException(404, 'Not found.');
        }

        $path = STORAGE_PATH . '/uploads/' . self::DIRECTORY . '/' . $requested;

        if (!is_file($path)) {
            throw new HttpException(404, 'Not found.');
        }

        $extension = strtolower((string) pathinfo($requested, PATHINFO_EXTENSION));
        $contentType = self::EXTENSIONS[$extension] ?? 'application/octet-stream';

        $body = (string) file_get_contents($path);

        return Response::text($body, 200)
            ->withHeader('Content-Type', $contentType)
            ->withHeader('Cache-Control', 'public, max-age=86400');
    }
}
