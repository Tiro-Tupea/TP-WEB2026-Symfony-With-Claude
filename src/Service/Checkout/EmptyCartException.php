<?php

declare(strict_types=1);

namespace App\Service\Checkout;

use App\Translation\TranslatableExceptionTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Tentative de commande avec un panier vide.
 */
final class EmptyCartException extends \DomainException implements TranslatableInterface
{
    use TranslatableExceptionTrait;

    public function __construct()
    {
        parent::__construct('Votre panier est vide.');
        $this->translatable('cart.empty');
    }
}
