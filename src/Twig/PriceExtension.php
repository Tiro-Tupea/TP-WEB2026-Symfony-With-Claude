<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Attribute\AsTwigFilter;

/**
 * Formate un montant en centimes (int) selon la locale (« 1 234,99 € » en fr, « €1,234.99 » en en),
 * sans jamais passer par un float.
 */
final class PriceExtension
{
    private const DEFAULT_LOCALE = 'fr';

    public function __construct(
        private readonly ?LocaleSwitcher $localeSwitcher = null,
    ) {
    }

    #[AsTwigFilter('price')]
    public function formatPrice(int $cents, ?string $locale = null): string
    {
        $locale ??= $this->localeSwitcher?->getLocale() ?? self::DEFAULT_LOCALE;
        $english = 'en' === strtolower(substr($locale, 0, 2));

        $negative = $cents < 0;
        $abs = abs($cents);
        $euros = (string) intdiv($abs, 100);
        $rest = str_pad((string) ($abs % 100), 2, '0', \STR_PAD_LEFT);

        // On groupe les chiffres (ASCII) avant d'insérer le séparateur éventuellement multi-octets :
        // strrev() inverserait les octets UTF-8 de U+202F.
        $groups = array_map(strrev(...), array_reverse(str_split(strrev($euros), 3)));

        if ($english) {
            return ($negative ? '-' : '').'€'.implode(',', $groups).'.'.$rest;
        }

        // Séparateur de milliers : espace insécable fine, convention fr_BE.
        return ($negative ? '-' : '').implode("\u{202F}", $groups).','.$rest."\u{00A0}€";
    }
}
