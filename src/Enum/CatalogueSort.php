<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Ordres de tri du catalogue (paramètre `tri`).
 */
enum CatalogueSort: string
{
    case Name = 'nom';
    case PriceAsc = 'prix-croissant';
    case PriceDesc = 'prix-decroissant';
    case Newest = 'nouveautes';

    public function label(): string
    {
        return match ($this) {
            self::Name => 'Nom (A à Z)',
            self::PriceAsc => 'Prix croissant',
            self::PriceDesc => 'Prix décroissant',
            self::Newest => 'Nouveautés',
        };
    }
}
