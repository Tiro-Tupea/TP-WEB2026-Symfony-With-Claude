<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Taux de TVA belges, exprimés en points de base (2100 = 21 %).
 */
enum VatRate: int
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
}
