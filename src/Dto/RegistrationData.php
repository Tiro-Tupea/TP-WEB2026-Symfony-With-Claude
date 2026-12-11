<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données d'inscription, immuables ; la confirmation du mot de passe est vérifiée par le formulaire.
 */
final readonly class RegistrationData
{
    public function __construct(
        #[Assert\NotBlank(message: 'L\'email est obligatoire.')]
        #[Assert\Email(message: 'Cet email n\'est pas valide.')]
        #[Assert\Length(max: 180)]
        public string $email = '',
        #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
        #[Assert\Length(max: 100)]
        #[Assert\Regex(InputRules::NAME_PATTERN, message: InputRules::NAME_MESSAGE)]
        public string $firstName = '',
        #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
        #[Assert\Length(max: 100)]
        #[Assert\Regex(InputRules::NAME_PATTERN, message: InputRules::NAME_MESSAGE)]
        public string $lastName = '',
        #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
        #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.')]
        #[Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Ce mot de passe est trop faible.')]
        public string $plainPassword = '',
    ) {
    }
}
