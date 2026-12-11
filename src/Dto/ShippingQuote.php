<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Frais de port calculés pour un sous-total (montants TTC en centimes).
 */
final readonly class ShippingQuote
{
    public function __construct(
        public int $feeInCents,
        public int $vatRateBasisPoints,
        public bool $isFree,
        public ?int $remainingForFreeShippingInCents,
    ) {
    }

    /** Aucun port (panier vide). */
    public static function none(): self
    {
        return new self(0, 0, false, null);
    }
}
