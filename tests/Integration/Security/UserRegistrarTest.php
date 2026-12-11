<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Security\EmailAlreadyUsedException;
use App\Security\UserRegistrar;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class UserRegistrarTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function donnees(string $email = 'jean@example.com', string $mdp = 'Vent-Anche-2026-xq!'): RegistrationData
    {
        return new RegistrationData(email: $email, firstName: '  Jean ', lastName: ' Dupont  ', plainPassword: $mdp);
    }

    public function testEmailNormaliseEnMinusculesSansEspaces(): void
    {
        self::bootKernel();
        $utilisateur = static::getContainer()->get(UserRegistrar::class)->register($this->donnees('  Jean.DUPONT@Example.COM '));

        $this->assertSame('jean.dupont@example.com', $utilisateur->getEmail());
        $this->assertSame('Jean', $utilisateur->getFirstName(), 'Le prénom doit être nettoyé.');
        $this->assertSame('Dupont', $utilisateur->getLastName(), 'Le nom doit être nettoyé.');
    }

    public function testMotDePasseEstHacheEtVerifiable(): void
    {
        self::bootKernel();
        $utilisateur = static::getContainer()->get(UserRegistrar::class)->register($this->donnees(mdp: 'Vent-Anche-2026-xq!'));

        $this->assertNotSame('Vent-Anche-2026-xq!', $utilisateur->getPassword(), 'Le mot de passe ne doit jamais être stocké en clair.');
        $this->assertStringNotContainsString('Vent-Anche-2026-xq!', $utilisateur->getPassword());
        $this->assertTrue(static::getContainer()->get('security.user_password_hasher')->isPasswordValid($utilisateur, 'Vent-Anche-2026-xq!'));
    }

    public function testRolesStockesVidesEtUtilisateurPersiste(): void
    {
        self::bootKernel();
        $utilisateur = static::getContainer()->get(UserRegistrar::class)->register($this->donnees());

        $enBase = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'jean@example.com']);
        $this->assertNotNull($enBase, 'L\'utilisateur doit être en base.');
        $this->assertSame($utilisateur->getId()->toRfc4122(), $enBase->getId()->toRfc4122());
        $this->assertSame(['ROLE_USER'], $enBase->getRoles(), 'Seul le rôle implicite ROLE_USER est attendu.');
    }

    public function testDoublonLeveEmailAlreadyUsedException(): void
    {
        self::bootKernel();
        UserFactory::createOne(['email' => 'jean@example.com']);

        $this->expectException(EmailAlreadyUsedException::class);
        static::getContainer()->get(UserRegistrar::class)->register($this->donnees());
    }

    public function testDoublonInsensibleALaCasse(): void
    {
        self::bootKernel();
        UserFactory::createOne(['email' => 'jean@example.com']);

        $this->expectException(EmailAlreadyUsedException::class);
        static::getContainer()->get(UserRegistrar::class)->register($this->donnees(' JEAN@example.com'));
    }

    public function testLoadUserByIdentifierIgnoreCasseEtEspaces(): void
    {
        self::bootKernel();
        $cree = UserFactory::createOne(['email' => 'client@example.com']);
        $depot = static::getContainer()->get(UserRepository::class);

        $trouve = $depot->loadUserByIdentifier('  CLIENT@Example.COM ');

        $this->assertInstanceOf(User::class, $trouve, 'La recherche doit normaliser l\'identifiant.');
        $this->assertSame($cree->getId()->toRfc4122(), $trouve->getId()->toRfc4122());
        $this->assertNull($depot->loadUserByIdentifier('autre@example.com'));
    }

    public function testUserNormaliseLEmailAuConstructeurEtDansSetEmail(): void
    {
        $this->assertSame('a@b.fr', (new User('  A@B.FR '))->getEmail());
        $this->assertSame('x@y.fr', (new User())->setEmail(' X@Y.Fr')->getEmail());
        $this->assertSame('a@b.fr', User::normaliserEmail("\tA@B.fr "));
    }
}
