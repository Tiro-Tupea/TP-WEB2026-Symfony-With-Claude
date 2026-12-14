<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Variation relative de stock saisie dans le back-office (positive : entrée, négative : sortie).
 */
final readonly class StockAdjustmentData
{
    public function __construct(
        #[Assert\NotNull(message: 'stock.delta_required')]
        #[Assert\Range(min: -10000, max: 10000, notInRangeMessage: 'stock.delta_range')]
        #[Assert\NotEqualTo(value: 0, message: 'stock.delta_zero')]
        public ?int $delta = null,
    ) {
    }
}
