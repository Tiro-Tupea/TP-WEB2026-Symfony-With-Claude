<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Paiement impossible pour une raison métier (statut inattendu, stock insuffisant) ; le message est affichable.
 */
final class PaymentException extends \RuntimeException
{
}
