<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Offset pagination helper.
 */
final class Paginator
{
    private int $total;

    private int $perPage;

    private int $currentPage;

    /** @param array<int,mixed> $items */
    private array $items;

    /**
     * @param array<int,mixed> $items
     */
    public function __construct(array $items, int $total, int $perPage, int $currentPage)
    {
        $this->items = $items;
        $this->total = $total;
        $this->perPage = max(1, $perPage);
        $this->currentPage = max(1, $currentPage);
    }

    /**
     * @param array<string,mixed> $options
     */
    public static function resolve(array $options = []): self
    {
        $perPage = (int) ($options['per_page'] ?? 25);
        $perPage = max(5, min(100, $perPage));
        $page = (int) ($options['page'] ?? 1);

        return new self([], 0, $perPage, $page);
    }

    /**
     * @return array<int,mixed>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasPages(): bool
    {
        return $this->lastPage() > 1;
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : ($this->currentPage - 1) * $this->perPage + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->currentPage * $this->perPage);
    }

    public function offset(): int
    {
        return ($this->currentPage - 1) * $this->perPage;
    }

    /**
     * @return array<int,array{label:string,url:string,active:bool,disabled:bool}>
     */
    public function links(string $baseUrl = '', string $queryKey = 'page'): array
    {
        $links = [];
        $last = $this->lastPage();
        $window = 2;

        for ($i = 1; $i <= $last; $i++) {
            if ($i === 1 || $i === $last || abs($i - $this->currentPage) <= $window) {
                $links[] = [
                    'label'    => (string) $i,
                    'url'      => self::pageUrl($baseUrl, $queryKey, $i),
                    'active'   => $i === $this->currentPage,
                    'disabled' => false,
                ];
                continue;
            }

            if (end($links)['label'] !== '…') {
                $links[] = ['label' => '…', 'url' => '#', 'active' => false, 'disabled' => true];
            }
        }

        return $links;
    }

    public static function pageUrl(string $baseUrl, string $queryKey, int $page): string
    {
        if ($baseUrl === '') {
            return '?' . $queryKey . '=' . $page;
        }

        $separator = strpos($baseUrl, '?') === false ? '?' : '&';

        return $baseUrl . $separator . $queryKey . '=' . $page;
    }
}
