<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formate un montant en centimes (int) en « 1 234,99 € », sans jamais passer par un float.
 */
final class PriceExtension
{
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $negative = $cents < 0;
        $abs = abs($cents);
        $euros = (string) intdiv($abs, 100);
        $rest = str_pad((string) ($abs % 100), 2, '0', \STR_PAD_LEFT);

        // Séparateur de milliers : espace insécable fine, convention fr_BE.
        // On groupe les chiffres (ASCII) avant d'insérer le séparateur multi-octets :
        // strrev() inverserait les octets UTF-8 de U+202F.
        $groups = array_map(strrev(...), array_reverse(str_split(strrev($euros), 3)));
        $grouped = implode("\u{202F}", $groups);

        return ($negative ? '-' : '').$grouped.','.$rest."\u{00A0}€";
    }
}
