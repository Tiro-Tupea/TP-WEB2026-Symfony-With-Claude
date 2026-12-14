<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\OrderItem;

/**
 * Ligne d'article d'un email de commande : valeurs scalaires uniquement (sérialisable sans Doctrine).
 */
final readonly class OrderEmailItem
{
    public function __construct(
        public string $productName,
        public ?string $productBrand,
        public int $quantity,
        public int $unitPriceInCents,
        public int $lineTotalInCents,
    ) {
    }

    public static function fromOrderItem(OrderItem $item): self
    {
        return new self(
            $item->getProductName(),
            $item->getProductBrand(),
            $item->getQuantity(),
            $item->getUnitPriceInCents(),
            $item->getLineTotalInCents(),
        );
    }
}
