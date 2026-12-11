<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ShippingQuote;
use App\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Calcule les frais de port (forfait, gratuit à partir d'un seuil) en centimes TTC.
 */
final readonly class ShippingCostCalculator
{
    public function __construct(
        #[Autowire('%app.shipping.flat_fee_in_cents%')]
        private int $flatFeeInCents,
        #[Autowire('%app.shipping.free_threshold_in_cents%')]
        private ?int $freeThresholdInCents,
        #[Autowire('%app.shipping.vat_rate_basis_points%')]
        private int $vatRateBasisPoints,
    ) {
        if ($flatFeeInCents < 0 || (null !== $freeThresholdInCents && $freeThresholdInCents < 0)) {
            throw new \InvalidArgumentException('Les montants de port ne peuvent pas être négatifs.');
        }
        if ($vatRateBasisPoints < 0 || $vatRateBasisPoints > 10000) {
            throw new \InvalidArgumentException('Le taux de TVA du port doit être compris entre 0 et 10000 points de base.');
        }
    }

    public function quote(int $subtotalInCents): ShippingQuote
    {
        if ($subtotalInCents < 0) {
            throw new \InvalidArgumentException('Le sous-total ne peut pas être négatif.');
        }

        if (null !== $this->freeThresholdInCents && $subtotalInCents >= $this->freeThresholdInCents) {
            return new ShippingQuote(0, $this->vatRateBasisPoints, true, null);
        }

        $remaining = null !== $this->freeThresholdInCents ? $this->freeThresholdInCents - $subtotalInCents : null;

        return new ShippingQuote($this->flatFeeInCents, $this->vatRateBasisPoints, false, $remaining);
    }

    /** Calcule sur le sous-total de la commande puis fige le port sur celle-ci. */
    public function applyTo(Order $order): void
    {
        $quote = $this->quote($order->getSubtotalInCents());
        $order->applyShipping($quote->feeInCents, $quote->vatRateBasisPoints);
    }
}
