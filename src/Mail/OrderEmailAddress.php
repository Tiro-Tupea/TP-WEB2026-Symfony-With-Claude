<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\Embeddable\Address;

/**
 * Adresse de livraison d'un email de commande : valeurs scalaires uniquement.
 */
final readonly class OrderEmailAddress
{
    public function __construct(
        public string $recipientName,
        public string $line1,
        public ?string $line2,
        public string $postalCode,
        public string $city,
    ) {
    }

    public static function fromAddress(Address $address): self
    {
        return new self(
            $address->getRecipientName(),
            $address->getLine1(),
            $address->getLine2(),
            $address->getPostalCode(),
            $address->getCity(),
        );
    }
}
