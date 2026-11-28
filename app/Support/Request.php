<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Immutable-ish wrapper around the current HTTP request.
 */
final class Request
{
    /**
     * Base path of the front controller, e.g. "/inslab/public".
     */
    private static ?string $basePath = null;

    /** @var array<string,mixed> */
    private array $query;

    /** @var array<string,mixed> */
    private array $body;

    /** @var array<string,string> */
    private array $headers;

    private string $method;

    private string $path;

    /** @var array<string,mixed> */
    private array $routeParams = [];

    public function __construct(string $method, string $path, array $query = [], array $body = [], array $headers = [])
    {
        $this->method = strtoupper($method);
        $this->path = $path === '' ? '/' : $path;
        $this->query = $query;
        $this->body = $body;
        $this->headers = $headers;
    }

    public static function capture(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = self::normalizePath($path);

        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[strtolower($name)] = (string) $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        $body = $_POST;

        $contentType = $headers['content-type'] ?? '';

        if ($body === [] && strpos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $body = $decoded;
                }
            }
        }

        return new self($method, $path, $_GET, $body, $headers);
    }

    /**
     * Base path where the front controller lives, e.g. "/inslab/public".
     *
     * Used to build URLs when the application is not installed in the
     * document root.
     */
    public static function basePath(): string
    {
        if (self::$basePath !== null) {
            return self::$basePath;
        }

        if (PHP_SAPI === 'cli' || !isset($_SERVER['SCRIPT_NAME'])) {
            self::$basePath = '';

            return self::$basePath;
        }

        $script = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);

        if ($script === '' || $script === '/') {
            self::$basePath = '';

            return self::$basePath;
        }

        if (strtolower(substr($script, -4)) === '.php') {
            $script = dirname($script);
        }

        $script = rtrim($script, '/');

        if ($script === '.' || $script === DIRECTORY_SEPARATOR) {
            $script = '';
        }

        self::$basePath = $script;

        return self::$basePath;
    }

    /**
     * Build an application URL, prefixed with the base path when the app is
     * not installed in the document root.
     */
    public static function url(string $path): string
    {
        if ($path === '') {
            return self::basePath() . '/';
        }

        if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0 || strpos($path, '//') === 0) {
            return $path;
        }

        if (strpos($path, '/') !== 0) {
            return $path;
        }

        $base = self::basePath();

        if ($base !== '' && ($path === $base || strpos($path, $base . '/') === 0)) {
            return $path;
        }

        return $base . $path;
    }

    /**
     * Strip the front controller path (and its file name) from the URL.
     */
    private static function normalizePath(string $path): string
    {
        $path = '/' . ltrim(str_replace('\\', '/', $path), '/');
        $base = self::basePath();

        if ($base !== '' && strpos($path, $base . '/') === 0) {
            $path = substr($path, strlen($base));
        } elseif ($base !== '' && $path === $base) {
            $path = '/';
        } elseif ($base !== '' && strtolower(substr($base, -7)) === '/public') {
            // Allow requests routed through the project root (e.g. /inslab/login)
            // to be dispatched by the front controller in public/.
            $root = substr($base, 0, -7);
            $root = $root === '' ? '' : rtrim($root, '/');

            if ($root !== '' && strpos($path, $root . '/') === 0) {
                $path = substr($path, strlen($root));
            } elseif ($root !== '' && $path === $root) {
                $path = '/';
            }
        }

        $front = basename(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php')));

        if ($front !== '' && strtolower(substr($front, -4)) === '.php') {
            if (strpos($path, '/' . $front) === 0) {
                $path = substr($path, strlen($front) + 1);
            }
        }

        if ($path === '' || $path === false) {
            $path = '/';
        }

        return $path;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /**
     * @return array<string,mixed>
     */
    public function query(): array
    {
        return $this->query;
    }

    /**
     * @return array<string,mixed>
     */
    public function body(): array
    {
        return $this->body;
    }

    /**
     * @return array<string,mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function input(string $key, $default = null)
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * @return mixed
     */
    public function post(string $key, $default = null)
    {
        return array_key_exists($key, $this->body) ? $this->body[$key] : $default;
    }

    /**
     * @return mixed
     */
    public function queryParam(string $key, $default = null)
    {
        return array_key_exists($key, $this->query) ? $this->query[$key] : $default;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function isSecure(): bool
    {
        if (($this->headers['x-forwarded-proto'] ?? '') === 'https') {
            return true;
        }

        return (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? 'off') !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443;
    }

    public function host(): string
    {
        return (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public function fullUrl(): string
    {
        return ($this->isSecure() ? 'https://' : 'http://') . $this->host() . $this->path();
    }

    public function wantsJson(): bool
    {
        $accept = $this->header('accept', '') ?? '';
        $requestedWith = $this->header('x-requested-with', '') ?? '';

        return strpos($accept, 'application/json') !== false
            || strtolower($requestedWith) === 'xmlhttprequest';
    }

    /**
     * @param array<string,mixed> $params
     */
    public function withRouteParams(array $params): self
    {
        $clone = clone $this;
        $clone->routeParams = $params;

        return $clone;
    }

    /**
     * @return array<string,mixed>
     */
    public function routeParams(): array
    {
        return $this->routeParams;
    }

    /**
     * @return mixed
     */
    public function routeParam(string $key, $default = null)
    {
        return $this->routeParams[$key] ?? $default;
    }

    /**
     * @return array<string,string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Uploaded file from $_FILES (error code 0 only).
     *
     * @return array{name:string,type:string,tmp_name:string,error:int,size:int}|null
     */
    public function file(string $key): ?array
    {
        foreach ($this->uploads($key) as $file) {
            if ($file['error'] === UPLOAD_ERR_OK) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Normalize single and multiple uploads from $_FILES into one list.
     *
     * Entries with UPLOAD_ERR_NO_FILE and an empty name are skipped, while
     * real errors are returned so callers can show a precise message.
     *
     * @return array<int,array{name:string,type:string,tmp_name:string,error:int,size:int}>
     */
    public function uploads(string $key): array
    {
        $file = $_FILES[$key] ?? null;

        if (!is_array($file) || !isset($file['name'])) {
            return [];
        }

        if (!is_array($file['name'])) {
            $single = $this->normalizeUpload(
                (string) $file['name'],
                (string) ($file['type'] ?? ''),
                (string) ($file['tmp_name'] ?? ''),
                (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE),
                (int) ($file['size'] ?? 0)
            );

            return $single === null ? [] : [$single];
        }

        $types    = is_array($file['type'] ?? null) ? $file['type'] : [];
        $tmpNames = is_array($file['tmp_name'] ?? null) ? $file['tmp_name'] : [];
        $errors   = is_array($file['error'] ?? null) ? $file['error'] : [];
        $sizes    = is_array($file['size'] ?? null) ? $file['size'] : [];
        $files    = [];

        foreach ($file['name'] as $index => $name) {
            $normalized = $this->normalizeUpload(
                (string) $name,
                (string) ($types[$index] ?? ''),
                (string) ($tmpNames[$index] ?? ''),
                (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE),
                (int) ($sizes[$index] ?? 0)
            );

            if ($normalized !== null) {
                $files[] = $normalized;
            }
        }

        return $files;
    }

    /**
     * @return array{name:string,type:string,tmp_name:string,error:int,size:int}|null
     */
    private function normalizeUpload(string $name, string $type, string $tmpName, int $error, int $size): ?array
    {
        if ($name === '' && $error === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return [
            'name'     => $name,
            'type'     => $type,
            'tmp_name' => $tmpName,
            'error'    => $error,
            'size'     => $size,
        ];
    }
}
