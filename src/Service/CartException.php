<?php

declare(strict_types=1);

namespace App\Service;

use App\Translation\TranslatableExceptionTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Opération de panier impossible ; affichable à l'utilisateur via `trans()` (clé du domaine « messages »).
 * `getMessage()` reste en français pour les journaux.
 */
final class CartException extends \DomainException implements TranslatableInterface
{
    use TranslatableExceptionTrait;

    /** @param array<string, mixed> $parameters paramètres ICU de la clé de traduction */
    public function __construct(string $message, string $translationKey, array $parameters = [])
    {
        parent::__construct($message);
        $this->translatable($translationKey, $parameters);
    }
}
