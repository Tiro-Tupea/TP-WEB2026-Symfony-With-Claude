<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Un compte existe déjà pour cet email.
 */
final class EmailAlreadyUsedException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Cet email est déjà utilisé.');
    }
}
