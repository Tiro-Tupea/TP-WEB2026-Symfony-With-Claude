<?php

declare(strict_types=1);

namespace App\Dto\Cart;

use App\Entity\Product;

/**
 * Ligne de panier en lecture seule (prix TTC courant, jamais issu de la session).
 */
final readonly class CartLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
        public int $unitPriceInCents,
        public int $lineTotalInCents,
        public int $maxQuantity,
    ) {
    }
}
