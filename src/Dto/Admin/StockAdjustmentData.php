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
        #[Assert\NotNull(message: 'La variation est obligatoire.')]
        #[Assert\Range(min: -10000, max: 10000, notInRangeMessage: 'La variation doit être comprise entre {{ min }} et {{ max }}.')]
        #[Assert\NotEqualTo(value: 0, message: 'La variation ne peut pas être nulle.')]
        public ?int $delta = null,
    ) {
    }
}
