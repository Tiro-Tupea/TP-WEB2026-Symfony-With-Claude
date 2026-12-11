<?php

declare(strict_types=1);

namespace App\Service\Checkout;

/**
 * Tentative de commande avec un panier vide.
 */
final class EmptyCartException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Votre panier est vide.');
    }
}
