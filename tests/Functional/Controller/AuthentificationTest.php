<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Tests\Support\CsrfAssistant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AuthentificationTest extends WebTestCase
{
    use CsrfAssistant;
    use Factories;
    use ResetDatabase;

    /** Les limiteurs (connexion, inscription) partagent un cache persistant : on le vide pour isoler chaque test. */
    protected function setUp(): void
    {
        parent::setUp();
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    private const MDP_VALIDE = 'Vent-Anche-2026-xq!';

    /**
     * @param array<string, mixed> $surcharge
     */
    private function inscrire(KernelBrowser $client, array $surcharge = [], ?string $jeton = null): void
    {
        $jeton ??= $this->jetonCsrfValide($client);
        $champs = array_replace_recursive([
            'firstName' => 'Jean',
            'lastName' => 'Dupont',
            'email' => 'jean@example.com',
            'plainPassword' => ['first' => self::MDP_VALIDE, 'second' => self::MDP_VALIDE],
            '_token' => $jeton,
        ], $surcharge);
        $client->request('POST', '/fr/inscription', ['registration_form' => $champs]);
    }

    private function connecter(KernelBrowser $client, string $email, string $mdp, ?string $jeton = null): void
    {
        $client->request('POST', '/fr/connexion', [
            '_username' => $email,
            '_password' => $mdp,
            '_csrf_token' => $jeton ?? $this->jetonCsrfValide($client, 'authenticate'),
        ]);
    }

    public function testPageConnexionRepondEn200(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/connexion');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="_username"]');
        $this->assertSelectorExists('input[name="_password"]');
    }

    public function testPageInscriptionRepondEn200(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/inscription');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form input[type="email"]');
    }

    public function testInscriptionReussieCreeUtilisateurConnecteEtRedirige(): void
    {
        $client = static::createClient();
        $this->inscrire($client, ['email' => '  Jean@Example.com ']);

        $this->assertResponseRedirects('/fr');
        $utilisateur = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'jean@example.com']);
        $this->assertNotNull($utilisateur, 'L\'utilisateur doit être créé avec un email normalisé.');
        $this->assertNotSame(self::MDP_VALIDE, $utilisateur->getPassword());

        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-success', 'Bienvenue, Jean');
        $this->assertSelectorTextContains('.user-nav', 'Mon compte', 'Le nouvel inscrit doit être connecté.');

        $client->request('GET', '/fr/compte');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.account-details', 'jean@example.com');
    }

    public function testInscriptionAvecEmailDejaUtiliseRepondEn422(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'jean@example.com']);

        $this->inscrire($client);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'Cet email est déjà utilisé.');
        $this->assertSame(1, static::getContainer()->get(UserRepository::class)->count([]), 'Aucun second compte ne doit être créé.');
    }

    public function testInscriptionAvecConfirmationDifferenteEstRefusee(): void
    {
        $client = static::createClient();
        $this->inscrire($client, ['plainPassword' => ['second' => 'Autre-Mdp-2026-zz!']]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'Les deux mots de passe doivent être identiques.');
        $this->assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'jean@example.com']));
    }

    public function testInscriptionAvecMotDePasseTropCourtEstRefusee(): void
    {
        $client = static::createClient();
        $this->inscrire($client, ['plainPassword' => ['first' => 'court', 'second' => 'court']]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'au moins 12 caractères');
        $this->assertSame(0, static::getContainer()->get(UserRepository::class)->count([]));
    }

    public function testInscriptionSansJetonCsrfEstRefusee(): void
    {
        $client = static::createClient();
        $client->request('POST', '/fr/inscription', ['registration_form' => [
            'firstName' => 'Jean', 'lastName' => 'Dupont', 'email' => 'jean@example.com',
            'plainPassword' => ['first' => self::MDP_VALIDE, 'second' => self::MDP_VALIDE],
        ]]);

        $this->assertResponseStatusCodeSame(422, 'Un POST sans jeton ne doit pas créer de compte.');
        $this->assertSame(0, static::getContainer()->get(UserRepository::class)->count([]));
    }

    public function testInscriptionAvecJetonCsrfInvalideEstRefusee(): void
    {
        $client = static::createClient();
        $this->inscrire($client, jeton: $this->jetonCsrfInvalide());

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, static::getContainer()->get(UserRepository::class)->count([]));
    }

    public function testConnexionReussieDonneAccesAuCompte(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'marie@example.com']);

        $this->connecter($client, 'marie@example.com', UserFactory::MOT_DE_PASSE_DEMO);

        $this->assertResponseRedirects();
        $client->request('GET', '/fr/compte');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.account-details', 'marie@example.com');
    }

    public function testConnexionAvecMauvaisMotDePasseAfficheUneErreur(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'marie@example.com']);

        $this->connecter($client, 'marie@example.com', 'mauvais-mot-de-passe');
        $client->followRedirect();

        $this->assertSelectorTextContains('.flash-error', 'Identifiants invalides.');
        $client->request('GET', '/fr/compte');
        $this->assertResponseRedirects('/fr/connexion', null, 'Aucune session ne doit avoir été ouverte.');
    }

    public function testConnexionSansJetonCsrfEstRefusee(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'marie@example.com']);

        $client->request('POST', '/fr/connexion', ['_username' => 'marie@example.com', '_password' => UserFactory::MOT_DE_PASSE_DEMO]);
        $client->followRedirect();

        $this->assertSelectorExists('.flash-error', 'Le jeton CSRF absent doit produire une erreur.');
        $client->request('GET', '/fr/compte');
        $this->assertResponseRedirects('/fr/connexion');
    }

    public function testConnexionAvecJetonCsrfInvalideEstRefusee(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'marie@example.com']);

        $this->connecter($client, 'marie@example.com', UserFactory::MOT_DE_PASSE_DEMO, $this->jetonCsrfInvalide());
        $client->followRedirect();

        $this->assertSelectorExists('.flash-error');
        $client->request('GET', '/fr/compte');
        $this->assertResponseRedirects('/fr/connexion');
    }

    public function testDeconnexionAvecJetonInvalideNeDeconnectePas(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', '/fr/deconnexion', ['_csrf_token' => $this->jetonCsrfInvalide()]);

        $client->request('GET', '/fr/compte');
        $this->assertResponseIsSuccessful('Une déconnexion sans jeton valide doit être ignorée ou refusée.');
    }

    public function testDeconnexionAvecJetonDeconnecteLUtilisateur(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', '/fr/deconnexion', ['_csrf_token' => $this->jetonCsrfValide($client, 'logout')]);

        $this->assertResponseRedirects('/fr');
        $client->request('GET', '/fr/compte');
        $this->assertResponseRedirects('/fr/connexion');
    }

    public function testDeconnexionEnGetEstRefusee(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/deconnexion');

        $this->assertResponseStatusCodeSame(405);
    }

    public function testCompteAnonymeRedirigeVersConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/compte');

        $this->assertResponseRedirects('/fr/connexion');
    }

    public function testUtilisateurConnecteRedirigeDepuisConnexionEtInscription(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/connexion');
        $this->assertResponseRedirects('/fr/compte');

        $client->request('GET', '/fr/inscription');
        $this->assertResponseRedirects('/fr/compte');
    }

    public function testAdminAnonymeEstRedirigeVersConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        $this->assertResponseRedirects('/fr/connexion', null, 'L\'access_control s\'applique avant le routage.');
    }

    public function testAdminInterditAuRoleUser(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testRoleAdminHeriteDeRoleUser(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create(['email' => 'admin@example.com']));

        $client->request('GET', '/fr/compte');

        $this->assertResponseIsSuccessful('ROLE_ADMIN doit hériter de ROLE_USER.');
        $this->assertSelectorTextContains('.account-details', 'admin@example.com');
    }

    public function testNavigationAnonymeAfficheConnexionEtInscription(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr');

        $this->assertSelectorTextContains('.user-nav', 'Connexion');
        $this->assertSelectorTextContains('.user-nav', 'Inscription');
        $this->assertSelectorTextNotContains('.user-nav', 'Mon compte');
        $this->assertSelectorNotExists('.logout-form');
    }

    public function testNavigationConnecteAfficheMonCompteEtDeconnexion(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/fr');

        $this->assertSelectorTextContains('.user-nav', 'Mon compte');
        $this->assertSelectorTextContains('.user-nav .logout-form', 'Déconnexion');
        $this->assertSelectorTextNotContains('.user-nav', 'Inscription');
    }

    public function testLimitationDesTentativesDeConnexionApresCinqEchecs(): void
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        UserFactory::createOne(['email' => 'cible@example.com']);

        for ($i = 0; $i < 5; ++$i) {
            $this->connecter($client, 'cible@example.com', 'mauvais-'.$i);
        }
        // Sixième tentative, même avec le bon mot de passe : bloquée.
        $this->connecter($client, 'cible@example.com', UserFactory::MOT_DE_PASSE_DEMO);
        $client->followRedirect();

        $this->assertSelectorExists('.flash-error', 'La connexion doit être refusée après 5 échecs.');
        $client->request('GET', '/fr/compte');
        $this->assertResponseRedirects('/fr/connexion');

        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testMessageDeLimitationEstTraduitEnFrancais(): void
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        UserFactory::createOne(['email' => 'cible@example.com']);

        for ($i = 0; $i < 6; ++$i) {
            $this->connecter($client, 'cible@example.com', 'mauvais-'.$i);
        }
        $client->followRedirect();

        $this->assertSelectorTextContains('.flash-error', 'Trop de tentatives', 'Le message de limitation doit être en français.');

        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testSixiemePostInscriptionRepondEn429SansCreerDeCompte(): void
    {
        $client = static::createClient();

        for ($i = 1; $i <= 5; ++$i) {
            // Confirmation différente : rejeté en 422, mais compté par le limiteur.
            $this->inscrire($client, ['email' => "u$i@example.com", 'plainPassword' => ['second' => 'Autre-Mdp-2026-zz!']]);
            $this->assertResponseStatusCodeSame(422, "POST n°$i : pas encore limité.");
        }

        $this->inscrire($client, ['email' => 'sixieme@example.com']);

        $this->assertResponseStatusCodeSame(429);
        $this->assertSelectorTextContains('.flash-error', 'Trop de demandes d\'inscription');
        $this->assertSame(0, static::getContainer()->get(UserRepository::class)->count([]), 'Aucun compte ne doit être créé.');
    }

    public function testLesGetInscriptionNeSontPasComptes(): void
    {
        $client = static::createClient();

        for ($i = 0; $i < 10; ++$i) {
            $client->request('GET', '/fr/inscription');
            $this->assertResponseStatusCodeSame(200);
        }

        $this->inscrire($client);
        $this->assertResponseRedirects('/fr', null, 'Le premier POST doit passer après 10 GET.');
    }

    public function testConnexionAvecEmailEnMajusculesEtEspacesReussit(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'client@example.com']);

        $this->connecter($client, '  CLIENT@Example.COM ', UserFactory::MOT_DE_PASSE_DEMO);

        $client->request('GET', '/fr/compte');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.account-details', 'client@example.com');
    }

    public function testCompteAnonymeResteRedirigeAvecIsGranted(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/compte');

        $this->assertResponseRedirects('/fr/connexion');
        $this->assertStringEndsWith('/fr/connexion', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testAdminRefuseSiAuthentifieUniquementParCookieRememberMe(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create(['email' => 'admin@example.com']);

        // Connexion réelle avec « se souvenir de moi », puis on jette la session : seul le cookie REMEMBERME reste.
        $client->request('POST', '/fr/connexion', [
            '_username' => 'admin@example.com',
            '_password' => UserFactory::MOT_DE_PASSE_DEMO,
            '_csrf_token' => $this->jetonCsrfValide($client, 'authenticate'),
            '_remember_me' => 'on',
        ]);
        $this->assertNotNull($client->getCookieJar()->get('REMEMBERME'), 'Le cookie remember-me doit être émis.');
        $client->getCookieJar()->expire(session_name() ?: 'MOCKSESSID');
        $client->getCookieJar()->expire('MOCKSESSID');
        $client->getCookieJar()->expire('PHPSESSID');

        $client->request('GET', '/admin');

        $this->assertContains($client->getResponse()->getStatusCode(), [302, 403], 'Un cookie remember-me seul ne donne pas accès à /admin.');
    }
}
