<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\UserFactory;
use App\Tests\Support\CsrfAssistant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Locale par défaut `fr` : les messages d'authentification viennent du domaine « security » (plus de correspondance en dur).
 */
final class LocaleFrancaiseTest extends WebTestCase
{
    use CsrfAssistant;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    protected function tearDown(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
        parent::tearDown();
    }

    private function connecter(KernelBrowser $client, string $email, string $mdp): void
    {
        $client->request('POST', '/fr/connexion', [
            '_username' => $email,
            '_password' => $mdp,
            '_csrf_token' => $this->jetonCsrfValide($client, 'authenticate'),
        ]);
    }

    public function testLaLocaleParDefautEstLeFrancais(): void
    {
        static::bootKernel();

        $this->assertSame('fr', static::getContainer()->getParameter('kernel.default_locale'));
        $this->assertSame('fr', static::getContainer()->get(TranslatorInterface::class)->getLocale());
    }

    public function testConnexionEchoueeAfficheLeMessageFrancaisDuDomaineSecurity(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'marie@example.com']);

        $this->connecter($client, 'marie@example.com', 'mauvais-mot-de-passe');
        $client->followRedirect();

        $this->assertSelectorTextContains('.flash-error', 'Identifiants invalides.');
        $this->assertSelectorTextNotContains('.flash-error', 'Invalid credentials');
    }

    public function testLimitationDesTentativesAfficheLeMessageFrancaisSurchargeParLeSite(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'cible@example.com']);

        for ($i = 0; $i < 6; ++$i) {
            $this->connecter($client, 'cible@example.com', 'mauvais-'.$i);
        }
        $client->followRedirect();

        $this->assertSelectorTextContains('.flash-error', 'Trop de tentatives de connexion échouées');
        $this->assertSelectorTextNotContains('.flash-error', 'Too many failed login attempts');
    }

    public function testLesMessagesDeLimitationSontTousSurchargesEnFrancais(): void
    {
        static::bootKernel();
        $traducteur = static::getContainer()->get(TranslatorInterface::class);

        $this->assertSame(
            'Trop de tentatives de connexion échouées, réessayez dans 3 minutes.',
            $traducteur->trans('Too many failed login attempts, please try again in %minutes% minutes.', ['%minutes%' => 3], 'security', 'fr'),
        );
        $this->assertSame(
            'Trop de tentatives de connexion échouées, réessayez dans 1 minute.',
            $traducteur->trans('Too many failed login attempts, please try again in %minutes% minute.', ['%minutes%' => 1], 'security', 'fr'),
        );
        $this->assertSame(
            'Trop de tentatives de connexion échouées, réessayez plus tard.',
            $traducteur->trans('Too many failed login attempts, please try again later.', [], 'security', 'fr'),
        );
    }
}
