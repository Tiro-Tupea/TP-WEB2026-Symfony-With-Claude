<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\CatalogueSort;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la liste du catalogue (?page=2&categorie=cuivres&q=flute&tri=prix-croissant).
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

        #[Assert\Length(max: 100)]
        public ?string $q = null,

        public CatalogueSort $tri = CatalogueSort::Name,
    ) {
    }

    /**
     * Terme de recherche nettoyé (espaces réduits), ou null s'il est vide.
     */
    public function searchTerm(): ?string
    {
        if (null === $this->q) {
            return null;
        }

        $terme = trim((string) preg_replace('/\s+/u', ' ', $this->q));

        return '' === $terme ? null : $terme;
    }
}
