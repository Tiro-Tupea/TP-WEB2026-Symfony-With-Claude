<?php

declare(strict_types=1);

namespace App\Pricing;

/**
 * Calculs de TVA en arithmétique entière (aucun float).
 */
final class Vat
{
    private const BASIS_POINTS = 10000;

    private function __construct()
    {
    }

    /**
     * Extrait la TVA contenue dans un montant TTC, arrondie au centime le plus proche
     * (demi au supérieur). Formule : TTC * taux / (10000 + taux).
     *
     * @param int $grossInCents     montant TTC en centimes
     * @param int $rateBasisPoints  taux en points de base (2100 = 21 %)
     */
    public static function extractFromGross(int $grossInCents, int $rateBasisPoints): int
    {
        if ($grossInCents < 0) {
            throw new \InvalidArgumentException('Le montant TTC ne peut pas être négatif.');
        }
        if ($rateBasisPoints < 0 || $rateBasisPoints > self::BASIS_POINTS) {
            throw new \InvalidArgumentException('Le taux de TVA doit être compris entre 0 et 10000 points de base.');
        }
        if (0 === $rateBasisPoints) {
            return 0;
        }

        $divisor = self::BASIS_POINTS + $rateBasisPoints;

        return intdiv(2 * $grossInCents * $rateBasisPoints + $divisor, 2 * $divisor);
    }
}
