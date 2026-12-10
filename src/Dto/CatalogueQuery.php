<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la liste du catalogue (?page=2&categorie=cuivres).
 */
final readonly class CatalogueQuery
{
    public const PER_PAGE = 12;

    public function __construct(
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(10000)]
        public int $page = 1,

        #[Assert\Length(max: 120)]
        #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')]
        public ?string $categorie = null,
    ) {
    }
}
