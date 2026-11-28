<?php

declare(strict_types=1);

namespace App\Support;

/**
 * HTTP exception carrying a status code (404, 403, 419, ...).
 */
class HttpException extends \RuntimeException
{
    private int $statusCode;

    /** @var array<string,mixed> */
    private array $context;

    /**
     * @param array<string,mixed> $context
     */
    public function __construct(int $statusCode, string $message = '', array $context = [])
    {
        parent::__construct($message, $statusCode);
        $this->statusCode = $statusCode;
        $this->context = $context;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string,mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }
}
