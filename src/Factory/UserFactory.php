<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Tous les comptes de démo partagent le mot de passe {@see self::MOT_DE_PASSE_DEMO}, haché par le hasher Symfony,
 * sauf si la variable d'environnement DEMO_ADMIN_PASSWORD est définie et non vide : elle le remplace alors pour tous
 * les comptes de démo (chargement des fixtures sur un serveur de préproduction, où `demo1234` serait public).
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public const MOT_DE_PASSE_DEMO = 'demo1234';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire(env: 'default::DEMO_ADMIN_PASSWORD')]
        private readonly ?string $motDePasseSurcharge = null,
    ) {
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

    private function motDePasse(): string
    {
        return null !== $this->motDePasseSurcharge && '' !== $this->motDePasseSurcharge ? $this->motDePasseSurcharge : self::MOT_DE_PASSE_DEMO;
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(function (User $utilisateur): void {
            $utilisateur->setPassword($this->passwordHasher->hashPassword($utilisateur, $this->motDePasse()));
        });
    }
}
