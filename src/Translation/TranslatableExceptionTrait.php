<?php

declare(strict_types=1);

namespace App\Translation;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rend une exception affichable à l'utilisateur dans sa langue : `getMessage()` reste en français (journaux),
 * `trans()` traduit la clé du domaine « messages ». À utiliser dans une classe qui implémente
 * {@see \Symfony\Contracts\Translation\TranslatableInterface}.
 */
trait TranslatableExceptionTrait
{
    private TranslatableMessage $translatableMessage;

    /** @param array<string, mixed> $parameters */
    private function translatable(string $key, array $parameters = []): void
    {
        $this->translatableMessage = new TranslatableMessage($key, $parameters, 'messages');
    }

    public function getTranslatableMessage(): TranslatableMessage
    {
        return $this->translatableMessage;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->translatableMessage->trans($translator, $locale);
    }
}
