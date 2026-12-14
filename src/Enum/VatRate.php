<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Taux de TVA belges, exprimés en points de base (2100 = 21 %).
 */
enum VatRate: int implements TranslatableInterface
{
    case Standard = 2100;
    case Intermediate = 1200;
    case Reduced = 600;
    case Zero = 0;

    public function label(): string
    {
        return match ($this) {
            self::Standard => '21 %',
            self::Intermediate => '12 %',
            self::Reduced => '6 %',
            self::Zero => '0 %',
        };
    }

    /**
     * Libellé traduit (domaine « messages », clé `enum.vat_rate.<valeur>`).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.vat_rate.'.(string) $this->value, [], 'messages', $locale);
    }
}
