<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Issue d'une tentative de paiement, telle que rapportée par la passerelle.
 */
enum PaymentResult: string
{
    case Success = 'success';
    case Failure = 'failure';
    case Abandoned = 'abandoned';
}
