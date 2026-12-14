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
        #[Assert\NotBlank(message: 'email.required')]
        #[Assert\Email(message: 'email.invalid')]
        #[Assert\Length(max: 180)]
        public string $email = '',
        #[Assert\NotBlank(message: 'first_name.required')]
        #[Assert\Length(max: 100)]
        #[Assert\Regex(InputRules::NAME_PATTERN, message: InputRules::NAME_MESSAGE)]
        public string $firstName = '',
        #[Assert\NotBlank(message: 'last_name.required')]
        #[Assert\Length(max: 100)]
        #[Assert\Regex(InputRules::NAME_PATTERN, message: InputRules::NAME_MESSAGE)]
        public string $lastName = '',
        #[Assert\NotBlank(message: 'password.required')]
        #[Assert\Length(min: 12, max: 4096, minMessage: 'password.too_short')]
        #[Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'password.too_weak')]
        public string $plainPassword = '',
    ) {
    }
}
