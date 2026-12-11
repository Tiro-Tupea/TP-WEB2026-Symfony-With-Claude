<?php

declare(strict_types=1);

namespace App\Tests\Integration\Factory;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mot de passe des comptes de démo : `demo1234` par défaut, surchargeable par DEMO_ADMIN_PASSWORD.
 */
final class UserFactoryMotDePasseTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        unset($_SERVER['DEMO_ADMIN_PASSWORD'], $_ENV['DEMO_ADMIN_PASSWORD']);
        parent::tearDown();
    }

    public function testMotDePasseParDefautSansVariable(): void
    {
        self::bootKernel();
        $utilisateur = UserFactory::new()->admin()->create(['email' => 'a@example.com']);

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($hasher->isPasswordValid($utilisateur, UserFactory::MOT_DE_PASSE_DEMO));
    }

    public function testVariableDemoAdminPasswordRemplaceLeMotDePasse(): void
    {
        $_SERVER['DEMO_ADMIN_PASSWORD'] = $_ENV['DEMO_ADMIN_PASSWORD'] = 'Autre-secret-de-demo-9!';
        self::bootKernel();
        $utilisateur = UserFactory::new()->admin()->create(['email' => 'b@example.com']);

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($hasher->isPasswordValid($utilisateur, 'Autre-secret-de-demo-9!'));
        $this->assertFalse($hasher->isPasswordValid($utilisateur, UserFactory::MOT_DE_PASSE_DEMO), 'demo1234 ne doit plus fonctionner.');
    }

    public function testVariableVideEstIgnoree(): void
    {
        $_SERVER['DEMO_ADMIN_PASSWORD'] = $_ENV['DEMO_ADMIN_PASSWORD'] = '';
        self::bootKernel();
        $utilisateur = UserFactory::new()->create(['email' => 'c@example.com']);

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($hasher->isPasswordValid($utilisateur, UserFactory::MOT_DE_PASSE_DEMO));
    }
}
