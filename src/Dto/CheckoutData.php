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
    /** Lettres Unicode, espaces, apostrophes (' et ’), traits d'union et points : ni chiffres, ni @, ni retours ligne. */
    public const NAME_PATTERN = '/^[\p{L}\p{M}][\p{L}\p{M} \'’.\-]*$/uD';
    public const NAME_MESSAGE = 'Ce champ ne peut contenir que des lettres, espaces, apostrophes, traits d\'union et points.';

    public function __construct(
        #[Assert\NotBlank(message: 'L\'email est obligatoire.', groups: ['guest'])]
        #[Assert\Email(message: 'Cet email n\'est pas valide.', groups: ['guest'])]
        #[Assert\Length(max: 180, groups: ['guest'])]
        public string $email = '',
        #[Assert\NotBlank(message: 'Le prénom est obligatoire.', groups: ['guest'])]
        #[Assert\Length(max: 100, groups: ['guest'])]
        #[Assert\Regex(self::NAME_PATTERN, message: self::NAME_MESSAGE, groups: ['guest'])]
        public string $firstName = '',
        #[Assert\NotBlank(message: 'Le nom est obligatoire.', groups: ['guest'])]
        #[Assert\Length(max: 100, groups: ['guest'])]
        #[Assert\Regex(self::NAME_PATTERN, message: self::NAME_MESSAGE, groups: ['guest'])]
        public string $lastName = '',
        #[Assert\NotBlank(message: 'Le nom du destinataire est obligatoire.')]
        #[Assert\Length(max: 150)]
        #[Assert\Regex(self::NAME_PATTERN, message: self::NAME_MESSAGE)]
        public string $recipientName = '',
        #[Assert\NotBlank(message: 'L\'adresse est obligatoire.')]
        #[Assert\Length(max: 255)]
        public string $line1 = '',
        #[Assert\Length(max: 255)]
        public ?string $line2 = null,
        #[Assert\NotBlank(message: 'Le code postal est obligatoire.')]
        #[Assert\Regex('/^[1-9]\d{3}$/D', message: 'Le code postal belge doit comporter 4 chiffres (1000 à 9999).')]
        public string $postalCode = '',
        #[Assert\NotBlank(message: 'La ville est obligatoire.')]
        #[Assert\Length(max: 100)]
        public string $city = '',
        #[Assert\Length(max: 30)]
        #[Assert\Regex('/^\+?[0-9 .\/-]{6,30}$/D', message: 'Numéro de téléphone invalide.')]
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
