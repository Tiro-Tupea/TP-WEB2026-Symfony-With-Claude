<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Tous les comptes de démo partagent le mot de passe {@see self::MOT_DE_PASSE_DEMO}, haché par le hasher Symfony.
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public const MOT_DE_PASSE_DEMO = 'demo1234';

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->userName().'@example.com',
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'roles' => [],
        ];
    }

    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(function (User $utilisateur): void {
            $utilisateur->setPassword($this->passwordHasher->hashPassword($utilisateur, self::MOT_DE_PASSE_DEMO));
        });
    }
}
