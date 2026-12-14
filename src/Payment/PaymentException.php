<?php

declare(strict_types=1);

namespace App\Payment;

use App\Translation\TranslatableExceptionTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Paiement impossible pour une raison métier (statut inattendu, stock insuffisant) ; affichable via `trans()`.
 * `getMessage()` reste en français pour les journaux.
 */
final class PaymentException extends \RuntimeException implements TranslatableInterface
{
    use TranslatableExceptionTrait;

    /** @param array<string, mixed> $parameters paramètres ICU de la clé de traduction */
    public function __construct(string $message, string $translationKey, array $parameters = [])
    {
        parent::__construct($message);
        $this->translatable($translationKey, $parameters);
    }
}
