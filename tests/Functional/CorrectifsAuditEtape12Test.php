<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CsrfAssistant;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Vich\UploaderBundle\Mapping\PropertyMappingFactory;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Non-régression des correctifs applicatifs de l'audit de sécurité de l'étape 12. */
final class CorrectifsAuditEtape12Test extends WebTestCase
{
    use CsrfAssistant;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    private function racinePublique(): string
    {
        return \dirname(__DIR__, 2).'/public';
    }

    /** @param array<string, mixed> $surcharge */
    private function inscrire(KernelBrowser $client, array $surcharge = []): void
    {
        $champs = array_replace_recursive([
            'firstName' => 'Jean',
            'lastName' => 'Dupont',
            'email' => 'jean@example.com',
            'plainPassword' => ['first' => 'Vent-Anche-2026-xq!', 'second' => 'Vent-Anche-2026-xq!'],
            '_token' => $this->jetonCsrfValide($client),
        ], $surcharge);
        $client->request('POST', '/fr/inscription', ['registration_form' => $champs]);
    }

    private function tenterConnexion(KernelBrowser $client, string $email, string $mdp, string $ip): void
    {
        $client->request('POST', '/fr/connexion', [
            '_username' => $email,
            '_password' => $mdp,
            '_csrf_token' => $this->jetonCsrfValide($client, 'authenticate'),
        ], [], ['REMOTE_ADDR' => $ip]);
    }

    // --- M2 -----------------------------------------------------------------------------------

    public function testInscriptionRefuseUnNomAvecChiffresOuUrl(): void
    {
        $client = static::createClient();

        $this->inscrire($client, ['firstName' => 'Jean2']);
        $this->assertResponseStatusCodeSame(422);

        $this->inscrire($client, ['lastName' => 'Cliquez https://evil.example']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'lettres');
    }

    public function testInscriptionAccepteUnNomLegitime(): void
    {
        $client = static::createClient();

        $this->inscrire($client, ['firstName' => 'Marie-Claire', 'lastName' => 'O\'Brien']);

        $this->assertResponseRedirects();
    }

    public function testCommandeRefuseUneAdresseAvecLienOuEmail(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->ajouterAuPanier($client, $produit);

        foreach (['Rue 1 https://evil.example', 'Payez sur www.evil.example', 'pirate@evil.example'] as $adresse) {
            $this->soumettreCommande($client, ['line1' => $adresse]);
            $this->assertResponseStatusCodeSame(422, $adresse);
        }
    }

    public function testCommandeAccepteUneAdresseBelgeReelle(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->ajouterAuPanier($client, $produit);

        $this->soumettreCommande($client, ['line1' => 'Chaussée de Waterloo 1050/3', 'line2' => 'bte 3, étage 2', 'city' => 'Ixelles']);

        $this->assertResponseStatusCodeSame(303);
    }

    private function ajouterAuPanier(KernelBrowser $client, Product $produit): void
    {
        $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client)->call('add');
        // TestLiveComponent désactive la capture des exceptions : on la rétablit pour les réponses 404/403.
        $client->catchExceptions(true);
    }

    /** @param array<string, mixed> $surcharge */
    private function soumettreCommande(KernelBrowser $client, array $surcharge): void
    {
        $champs = array_replace([
            'recipientName' => 'Jeanne Martin', 'line1' => 'Rue de la Loi 16', 'line2' => '', 'postalCode' => '1000',
            'city' => 'Bruxelles', 'phone' => '+32 2 123 45 67', 'firstName' => 'Jeanne', 'lastName' => 'Martin',
            'email' => 'jeanne@example.com', '_token' => $this->jetonCsrfValide($client),
        ], $surcharge);
        $client->request('POST', '/fr/commander', ['checkout_form' => $champs]);
    }

    // --- B2 -----------------------------------------------------------------------------------

    public function testAdminPleinementAuthentifieAccedeALaCommandeDUnTiers(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/fr/commande/'.$commande->getId()->toRfc4122());

        $this->assertResponseIsSuccessful();
    }

    public function testAdminConnecteParRememberMeNAccedePasALaCommandeDUnTiers(): void
    {
        $client = static::createClient();
        UserFactory::new()->admin()->create(['email' => 'admin@example.com']);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();
        $this->assertSame(OrderStatus::PendingPayment, $commande->getStatus());

        $client->request('POST', '/fr/connexion', [
            '_username' => 'admin@example.com',
            '_password' => UserFactory::MOT_DE_PASSE_DEMO,
            '_csrf_token' => $this->jetonCsrfValide($client, 'authenticate'),
            '_remember_me' => 'on',
        ]);
        $this->assertNotNull($client->getCookieJar()->get('REMEMBERME'), 'Le cookie remember-me doit être émis.');
        // On jette la session : seul le cookie REMEMBERME reste.
        foreach (['MOCKSESSID', 'PHPSESSID', session_name() ?: 'MOCKSESSID'] as $nom) {
            $client->getCookieJar()->expire($nom);
        }

        $client->request('GET', '/fr/commande/'.$commande->getId()->toRfc4122());

        $this->assertResponseStatusCodeSame(404);
    }

    // --- B3 -----------------------------------------------------------------------------------

    public function testLiipNeSertQueLesImagesDuDossierDesProduits(): void
    {
        $client = static::createClient();
        $horsProduits = $this->racinePublique().'/test-hors-produits.png';
        copy($this->racinePublique().'/uploads/products/demo/cors.png', $horsProduits);

        try {
            $client->request('GET', '/media/cache/resolve/product_thumbnail/test-hors-produits.png');
            $this->assertResponseStatusCodeSame(404, 'Une image hors de uploads/products ne doit pas être servie.');

            $client->request('GET', '/media/cache/resolve/product_thumbnail/uploads/products/demo/cors.png');
            $this->assertResponseStatusCodeSame(404, 'L\'ancien chemin préfixé n\'existe plus.');

            $client->request('GET', '/media/cache/resolve/product_thumbnail/demo/cors.png');
            $this->assertResponseRedirects('http://localhost/media/cache/product_thumbnail/demo/cors.png', null, 'Une image produit est toujours servie.');
        } finally {
            @unlink($horsProduits);
        }
    }

    public function testLeCatalogueAfficheLesMiniaturesDesProduits(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['imageFilename' => 'demo/cors.png', 'stock' => 3]);

        $client->request('GET', '/fr');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('img[src*="/media/cache/"][src*="demo/cors.png"]');
    }

    // --- B4 -----------------------------------------------------------------------------------

    public function testLeNomDuFichierTeleverseNeContientPasLeNomDOrigine(): void
    {
        static::bootKernel();
        $source = tempnam(sys_get_temp_dir(), 'img');
        $this->assertNotFalse($source);
        copy($this->racinePublique().'/uploads/products/demo/cors.png', $source);
        $fichier = new UploadedFile($source, 'mon-nom-origine-SECRET.php.png', 'image/png', null, true);

        $produit = ProductFactory::createOne();
        $produit->setImageFile($fichier);
        $mapping = static::getContainer()->get(PropertyMappingFactory::class)->fromField($produit, 'imageFile');
        $this->assertNotNull($mapping);
        $nom = $mapping->getNamer()->name($produit, $mapping);
        @unlink($source);

        $this->assertStringNotContainsString('SECRET', $nom);
        $this->assertStringNotContainsString('origine', $nom);
        $this->assertStringNotContainsString('php', $nom);
        $this->assertMatchesRegularExpression('/^[0-9a-f]+\.png$/', $nom, 'Extension déduite du type MIME.');
    }

    // --- B5 -----------------------------------------------------------------------------------

    public function testLimiteurParCompteBloqueLa21eTentativeDepuisDesIpDifferentes(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'cible@example.com']);

        for ($i = 1; $i <= 20; ++$i) {
            $this->tenterConnexion($client, 'cible@example.com', 'mauvais-'.$i, '10.1.0.'.$i);
            $client->followRedirect();
            $this->assertSelectorTextNotContains('.flash-error', 'Trop de tentatives', "Tentative n°$i : pas encore limitée.");
        }

        $this->tenterConnexion($client, 'Cible@Example.com ', 'mauvais-21', '10.1.0.99');
        $client->followRedirect();

        $this->assertSelectorTextContains('.flash-error', 'Trop de tentatives');
    }

    public function testLeLimiteurParCompteNAffectePasUnAutreCompte(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'cible@example.com']);
        UserFactory::createOne(['email' => 'autre@example.com']);

        for ($i = 1; $i <= 21; ++$i) {
            $this->tenterConnexion($client, 'cible@example.com', 'mauvais-'.$i, '10.2.0.'.$i);
        }
        $this->tenterConnexion($client, 'autre@example.com', 'mauvais', '10.2.1.1');
        $client->followRedirect();

        $this->assertSelectorTextNotContains('.flash-error', 'Trop de tentatives');
    }
}
