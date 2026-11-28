<?php

declare(strict_types=1);

namespace App\Support;

/**
 * HTTP response builder.
 */
final class Response
{
    private int $status;

    /** @var array<string,string> */
    private array $headers;

    private string $body;

    /** @var array<string,mixed> */
    private array $cookies = [];

    private function __construct(string $body, int $status = 200, array $headers = [])
    {
        $this->body = $body;
        $this->status = $status;
        $this->headers = $headers;
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function json(array $data, int $status = 200): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self($encoded === false ? '{}' : $encoded, $status, [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self('', $status, ['Location' => Request::url($url)]);
    }

    public static function download(string $path, string $filename, string $contentType = 'application/octet-stream'): self
    {
        $response = new self('', 200, [
            'Content-Type'        => $contentType,
            'Content-Disposition' => 'attachment; filename="' . str_replace('"', '', $filename) . '"',
            'Content-Length'      => (string) (is_file($path) ? filesize($path) : 0),
        ]);

        $response->body = is_file($path) ? (string) file_get_contents($path) : '';

        return $response;
    }

    public static function text(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * @param array<string,string> $cookies
     */
    public function withCookies(array $cookies): self
    {
        $this->cookies = $cookies;

        return $this;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /**
     * @param array<string,string> $headers
     */
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            $this->headers[$name] = $value;
        }

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * @return array<string,string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }

            foreach ($this->cookies as $name => $value) {
                setcookie($name, $value, [
                    'expires'  => time() + 86400,
                    'path'     => '/',
                    'secure'   => Request::capture()->isSecure(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }

        echo $this->body;
    }
}
