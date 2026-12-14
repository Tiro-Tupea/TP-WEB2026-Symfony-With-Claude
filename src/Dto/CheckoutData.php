<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Embeddable\Address;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données de validation de commande ; les coordonnées (groupe « guest ») ne concernent que les invités.
 */
final readonly class CheckoutData
{
    public function __construct(
        #[Assert\NotBlank(message: 'email.required', groups: ['guest'])]
        #[Assert\Email(message: 'email.invalid', groups: ['guest'])]
        #[Assert\Length(max: 180, groups: ['guest'])]
        public string $email = '',
        #[Assert\NotBlank(message: 'first_name.required', groups: ['guest'])]
        #[Assert\Length(max: 100, groups: ['guest'])]
        #[Assert\Regex(InputRules::NAME_PATTERN, message: InputRules::NAME_MESSAGE, groups: ['guest'])]
        public string $firstName = '',
        #[Assert\NotBlank(message: 'last_name.required', groups: ['guest'])]
        #[Assert\Length(max: 100, groups: ['guest'])]
        #[Assert\Regex(InputRules::NAME_PATTERN, message: InputRules::NAME_MESSAGE, groups: ['guest'])]
        public string $lastName = '',
        #[Assert\NotBlank(message: 'recipient_name.required')]
        #[Assert\Length(max: 150)]
        #[Assert\Regex(InputRules::NAME_PATTERN, message: InputRules::NAME_MESSAGE)]
        public string $recipientName = '',
        #[Assert\NotBlank(message: 'address.required')]
        #[Assert\Length(max: 255)]
        #[Assert\Regex(InputRules::ADDRESS_PATTERN, message: InputRules::ADDRESS_MESSAGE)]
        public string $line1 = '',
        #[Assert\Length(max: 255)]
        #[Assert\Regex(InputRules::ADDRESS_PATTERN, message: InputRules::ADDRESS_MESSAGE)]
        public ?string $line2 = null,
        #[Assert\NotBlank(message: 'postal_code.required')]
        #[Assert\Regex('/^[1-9]\d{3}$/D', message: 'postal_code.invalid')]
        public string $postalCode = '',
        #[Assert\NotBlank(message: 'city.required')]
        #[Assert\Length(max: 100)]
        #[Assert\Regex(InputRules::ADDRESS_PATTERN, message: InputRules::ADDRESS_MESSAGE)]
        public string $city = '',
        #[Assert\Length(max: 30)]
        #[Assert\Regex('/^\+?[0-9 .\/-]{6,30}$/D', message: 'phone.invalid')]
        public ?string $phone = null,
    ) {
    }

    /** Adresse email normalisée (minuscules, sans espaces) : clé du limiteur par email. */
    public function normalizedEmail(): string
    {
        return mb_strtolower(trim($this->email));
    }

    /** La livraison ne se fait qu'en Belgique (ADR 0002). */
    public function toAddress(): Address
    {
        return new Address($this->recipientName, $this->line1, $this->line2, $this->postalCode, $this->city, 'BE', $this->phone);
    }
}
