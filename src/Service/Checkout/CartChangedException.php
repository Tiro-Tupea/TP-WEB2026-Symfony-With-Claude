<?php

declare(strict_types=1);

namespace App\Service\Checkout;

/**
 * Le panier ne correspond plus à l'état du catalogue (produit retiré, stock insuffisant).
 */
final class CartChangedException extends \DomainException
{
    /** @param list<string> $messages */
    public function __construct(private readonly array $messages)
    {
        parent::__construct(implode(' ', $messages));
    }

    /** @return list<string> */
    public function getMessages(): array
    {
        return $this->messages;
    }
}
