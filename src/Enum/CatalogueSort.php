<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Ordres de tri du catalogue (paramètre `tri`).
 */
enum CatalogueSort: string implements TranslatableInterface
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

    /**
     * Libellé traduit (domaine « messages », clé `enum.catalogue_sort.<valeur>`).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.catalogue_sort.'.$this->value, [], 'messages', $locale);
    }
}
