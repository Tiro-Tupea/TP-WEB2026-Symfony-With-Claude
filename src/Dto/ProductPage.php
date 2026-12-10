<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Product;

/**
 * Une page de résultats du catalogue.
 */
final readonly class ProductPage
{
    /**
     * @param list<Product> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }

    public function pageCount(): int
    {
        return max(1, intdiv($this->total + $this->perPage - 1, $this->perPage));
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pageCount();
    }
}
