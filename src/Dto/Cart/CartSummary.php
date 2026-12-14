<?php

declare(strict_types=1);

namespace App\Dto\Cart;

use App\Dto\ShippingQuote;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Vue calculée du panier : lignes, sous-total, port et total (centimes TTC).
 */
final readonly class CartSummary
{
    /**
     * @param list<CartLine> $lines
     * @param list<TranslatableInterface> $notices corrections apportées au panier (produit retiré, quantité réduite…)
     */
    public function __construct(
        public array $lines,
        public int $itemCount,
        public int $subtotalInCents,
        public ShippingQuote $shipping,
        public int $totalInCents,
        public array $notices = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines;
    }
}
