<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use App\Tests\Support\CsrfAssistant;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CheckoutTest extends WebTestCase
{
    use CsrfAssistant;

    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;
    use TrouveEntites;

    /** Le limiteur de commandes partage un cache persistant : on le vide pour isoler chaque test. */
    protected function setUp(): void
    {
        parent::setUp();
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    private function ajouterAuPanier(KernelBrowser $client, Product $produit, int $quantite = 1): void
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        if (1 !== $quantite) {
            $bouton->set('quantity', $quantite);
        }
        $bouton->call('add');
        // TestLiveComponent désactive la capture des exceptions : on la rétablit pour les réponses 404/403.
        $client->catchExceptions(true);
    }

    /** @param array<string, mixed> $surcharge */
    /** @param array<string, string> $serveur */
    /**
     * @param array<string, mixed> $surcharge
     * @param array<string, mixed> $serveur
     */
    private function soumettre(KernelBrowser $client, array $surcharge = [], bool $invite = true, array $serveur = []): void
    {
        $champs = [
            'recipientName' => 'Jeanne Martin',
            'line1' => 'Rue de la Loi 16',
            'line2' => '',
            'postalCode' => '1000',
            'city' => 'Bruxelles',
            'phone' => '+32 2 123 45 67',
            '_token' => $this->jetonCsrfValide($client),
        ];
        if ($invite) {
            $champs += ['firstName' => 'Jeanne', 'lastName' => 'Martin', 'email' => 'jeanne@example.com'];
        }
        $client->request('POST', '/fr/commander', ['checkout_form' => array_replace($champs, $surcharge)], [], $serveur);
    }

    private function uuidDepuisRedirection(KernelBrowser $client): string
    {
        $this->assertSame(1, preg_match('#/paiement/([0-9a-f-]{36})$#', (string) $client->getResponse()->headers->get('Location'), $m), 'La redirection doit viser /paiement/{uuid}.');

        return $m[1];
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /** Modifie un produit via l'EntityManager courant (le noyau est réamorcé entre deux requêtes du client). */
    private function modifierProduit(Product $produit, callable $modification): void
    {
        $em = $this->em();
        $gere = $em->find(Product::class, $produit->getId());
        $modification($gere);
        $em->flush();
    }

    private function commandeSoumise(?User $client = null, ?Product $produit = null): Order
    {
        $produit ??= ProductFactory::createOne(['stock' => 10]);
        $fabrique = OrderFactory::new()->avecLignes([[$produit, 1]])->soumise();
        if (null !== $client) {
            $fabrique = $fabrique->pour($client);
        }

        return $fabrique->create();
    }

    public function testPanierVideRedirigeVersLePanier(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/commander');

        $this->assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'Votre panier est vide.');
    }

    public function testPageDeCommandeInviteAfficheLesChampsDeContactEtLeRecapitulatif(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['name' => 'Cor anglais', 'priceInCents' => 2000, 'stock' => 5]), 2);

        $client->request('GET', '/fr/commander');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="checkout_form[email]"]');
        $this->assertSelectorExists('input[name="checkout_form[firstName]"]');
        $this->assertSelectorTextContains('.checkout-summary', 'Cor anglais');
        $this->assertSelectorTextContains('.checkout-summary', "40,00\u{00A0}€");
        $this->assertSelectorTextContains('.checkout-summary .cart-total-value', "49,90\u{00A0}€");
    }

    public function testFormulaireInviteInvalideRepondEn422AvecLesErreurs(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $this->soumettre($client, ['email' => 'pas-un-email', 'postalCode' => '0999', 'line1' => '']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'Cet email n\'est pas valide.');
        $this->assertSelectorTextContains('body', 'Le code postal belge doit comporter 4 chiffres');
        $this->assertSelectorTextContains('body', 'L\'adresse est obligatoire.');
        $this->assertSame(0, static::getContainer()->get(OrderRepository::class)->count([]));
    }

    public function testCommandeDepuisUneAutreOrigineEstRefusee(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $this->soumettre($client, ['_token' => $this->jetonCsrfInvalide()], serveur: ['HTTP_REFERER' => 'https://evil.example/', 'HTTP_SEC_FETCH_SITE' => 'cross-site']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, static::getContainer()->get(OrderRepository::class)->count([]));
    }

    public function testCommandeInviteValideRedirigeEnTroisCentTroisEtCreeLaCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 10]);
        $this->ajouterAuPanier($client, $produit, 3);

        $this->soumettre($client);

        $this->assertResponseStatusCodeSame(303);
        $id = $this->uuidDepuisRedirection($client);
        $commande = $this->em()->find(Order::class, $id);
        $this->assertNotNull($commande);
        $this->assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        $this->assertTrue($commande->isGuest());
        $this->assertSame('jeanne@example.com', $commande->getCustomerEmail());
        $this->assertSame(5997, $commande->getSubtotalInCents());
        $this->assertSame(990, $commande->getShippingInCents());
        $this->assertSame(6987, $commande->getTotalInCents());

        $client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.flash-success', $commande->getReference());
        $this->assertSelectorTextContains('h1', $commande->getReference());
        $this->assertSelectorTextContains('body', 'En attente de paiement');
        $this->assertSelectorTextContains('.cart-totals', "69,87\u{00A0}€");

        $client->request('GET', '/fr/panier');
        $this->assertSelectorTextContains('body', 'Votre panier est vide.', 'Le panier est vidé après la commande.');
    }

    public function testStockNEstPasDecrementeParLeCheckout(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->ajouterAuPanier($client, $produit, 4);

        $this->soumettre($client);

        $this->assertResponseStatusCodeSame(303);
        $this->em()->clear();
        $this->assertSame(10, $this->trouver(Product::class, $produit->getId())->getStock());
    }

    public function testPageDeCommandeInviteAccessibleDansLaMemeSessionEtInterditeAilleurs(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));
        $this->soumettre($client);
        $id = $this->uuidDepuisRedirection($client);

        $client->request('GET', '/fr/commande/'.$id);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Referrer-Policy', 'no-referrer');

        $client->restart();
        $client->request('GET', '/fr/commande/'.$id);
        $this->assertResponseStatusCodeSame(404, 'Un autre visiteur ne doit pas voir la commande (404, pas 403).');
    }

    public function testUrlSigneeDeSuiviDonneAccesALInviteSansSession(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));
        $this->soumettre($client);
        $id = $this->uuidDepuisRedirection($client);
        $client->request('GET', '/fr/commande/'.$id);
        $lien = $client->getCrawler()->filter('a[href*="/suivi"]');
        $this->assertCount(1, $lien, 'La page de confirmation doit proposer le lien de suivi.');
        $url = (string) $lien->attr('href');

        $client->restart();
        $client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'CMD-');
        $this->assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
    }

    public function testUrlSigneeAlterreEstRefusee(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));
        $this->soumettre($client);
        $id = $this->uuidDepuisRedirection($client);
        $client->request('GET', '/fr/commande/'.$id);
        $url = (string) $client->getCrawler()->filter('a[href*="/suivi"]')->attr('href');

        $visiteur = $client;
        $visiteur->restart();
        $visiteur->catchExceptions(true);
        foreach ([
            'hash modifié' => preg_replace('/(_hash=)./', '${1}0', $url),
            'sans signature' => '/fr/commande/'.$id.'/suivi',
            'identifiant d\'une autre commande' => preg_replace('#/fr/commande/[0-9a-f-]{36}/#', '/fr/commande/'.\Symfony\Component\Uid\Uuid::v7()->toRfc4122().'/', $url),
        ] as $cas => $urlAlteree) {
            $visiteur->request('GET', (string) $urlAlteree);
            $this->assertContains($visiteur->getResponse()->getStatusCode(), [403, 404], \sprintf('Cas « %s » : l\'accès doit être refusé.', $cas));
        }
    }

    public function testUrlSigneeExpireeEstRefusee(): void
    {
        $client = static::createClient();
        $commande = $this->commandeSoumise();
        $signeur = static::getContainer()->get(UriSigner::class);
        $base = 'http://localhost/fr/commande/'.$commande->getId()->toRfc4122().'/suivi';

        $client->request('GET', $signeur->sign($base, new \DateTimeImmutable('+1 hour')));
        $this->assertResponseIsSuccessful('Témoin : le même lien non expiré doit fonctionner.');

        $client->request('GET', $signeur->sign($base, new \DateTimeImmutable('-1 hour')));

        $this->assertContains($client->getResponse()->getStatusCode(), [403, 404], 'Un lien expiré doit être refusé.');
    }

    public function testClientConnecteCommandeSansChampsDeContactEtVoitSaCommande(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne(['email' => 'paul@example.com', 'firstName' => 'Paul', 'lastName' => 'Durand']);
        $client->loginUser($utilisateur);
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $crawler = $client->request('GET', '/fr/commander');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('input[name="checkout_form[email]"]');
        $this->assertSelectorNotExists('input[name="checkout_form[firstName]"]');
        $this->assertSame('Paul Durand', $crawler->filter('input[name="checkout_form[recipientName]"]')->attr('value'), 'Le destinataire est pré-rempli.');
        $this->assertSelectorTextContains('body', 'paul@example.com');

        $this->soumettre($client, ['recipientName' => 'Paul Durand'], invite: false);

        $this->assertResponseStatusCodeSame(303);
        $commande = $this->trouver(Order::class, $this->uuidDepuisRedirection($client));
        $this->assertSame('paul@example.com', $commande->getCustomerEmail());
        $this->assertSame($utilisateur->getId()->toRfc4122(), $commande->getCustomer()?->getId()->toRfc4122());
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href*="/suivi"]', 'Pas de lien de suivi pour un client connecté.');
    }

    public function testProprietaireVoitSaCommandeEtUnAutreClientNon(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $intrus = UserFactory::createOne();
        $commande = $this->commandeSoumise($proprietaire);
        $url = '/fr/commande/'.$commande->getId()->toRfc4122();

        $client->loginUser($proprietaire);
        $client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', $commande->getReference());

        $client->restart();
        $client->loginUser($intrus);
        $client->request('GET', $url);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testAdminVoitToutesLesCommandes(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();
        $commande = $this->commandeSoumise(UserFactory::createOne());

        $client->loginUser($admin);
        $client->request('GET', '/fr/commande/'.$commande->getId()->toRfc4122());

        $this->assertResponseIsSuccessful();
    }

    public function testCommandeInexistanteRepondEn404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/commande/'.\Symfony\Component\Uid\Uuid::v7()->toRfc4122());

        $this->assertResponseStatusCodeSame(404);
    }

    public function testProduitDevenuIndisponibleAvantLaValidationRedirigeVersLePanierSansCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Euphonium']);
        $this->ajouterAuPanier($client, $produit, 2);
        $this->modifierProduit($produit, static fn (Product $p) => $p->setIsActive(false));

        $this->soumettre($client);

        $this->assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'Votre panier est vide.');
        $this->assertSame(0, static::getContainer()->get(OrderRepository::class)->count([]));
    }

    public function testQuantiteRamenedeAuStockLorsDuPostNeCreePasLaCommandeEtAfficheLaNotice(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Saxhorn']);
        $this->ajouterAuPanier($client, $produit, 4);
        $this->modifierProduit($produit, static fn (Product $p) => $p->setStock(1));

        $this->soumettre($client);

        $this->assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'ramenée à 1');
        $this->assertSame(0, static::getContainer()->get(OrderRepository::class)->count([]));
    }

    public function testLeLimiteurBloqueApresDixCommandes(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 100]);

        for ($i = 1; $i <= 10; ++$i) {
            $this->ajouterAuPanier($client, $produit);
            // Emails distincts : le limiteur par email (3 / heure) ne doit pas masquer le limiteur par IP.
            $this->soumettre($client, ['email' => \sprintf('client%d@example.com', $i)]);
            $this->assertResponseStatusCodeSame(303, \sprintf('La commande %d doit être acceptée.', $i));
        }

        $this->ajouterAuPanier($client, $produit);
        $this->soumettre($client, ['email' => 'client11@example.com']);

        $this->assertResponseStatusCodeSame(429);
        $this->assertSelectorTextContains('.flash-error', 'Trop de commandes');
        $this->assertSame(10, static::getContainer()->get(OrderRepository::class)->count([]), 'La 11e commande ne doit pas être créée.');
    }

    public function testLeLimiteurParEmailBloqueLaQuatriemeCommandeMemeDepuisUneAutreIp(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 100]);

        foreach (['victime@example.com', 'Victime@Example.com', ' VICTIME@example.com'] as $i => $email) {
            $this->ajouterAuPanier($client, $produit);
            $this->soumettre($client, ['email' => $email], serveur: ['REMOTE_ADDR' => '10.0.0.'.($i + 1)]);
            $this->assertResponseStatusCodeSame(303, \sprintf('La commande %d doit être acceptée.', $i + 1));
        }

        $this->ajouterAuPanier($client, $produit);
        $this->soumettre($client, ['email' => 'VICTIME@example.com'], serveur: ['REMOTE_ADDR' => '10.0.0.99']);

        $this->assertResponseStatusCodeSame(429, 'Le limiteur par email (clé normalisée) doit s\'appliquer quelle que soit l\'IP.');
        $this->assertSame(3, static::getContainer()->get(OrderRepository::class)->count([]));
    }

    public function testNomInviteAvecAdresseEmailEstRefuse(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $this->soumettre($client, ['firstName' => 'victime@example.com']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, static::getContainer()->get(OrderRepository::class)->count([]));
    }

    public function testLeLienDeSuiviExpireAuBoutDeSeptJours(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));
        $this->soumettre($client);
        $id = $this->uuidDepuisRedirection($client);
        $client->request('GET', '/fr/commande/'.$id);
        $url = (string) $client->getCrawler()->filter('a[href*="/suivi"]')->attr('href');

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $requete);
        $this->assertArrayHasKey('_expiration', $requete);
        $this->assertEqualsWithDelta(time() + 7 * 86400, (int) $requete['_expiration'], 120, 'Le lien doit expirer dans 7 jours.');
        $this->assertSelectorTextContains('body', 'valable 7 jours');
    }

    public function testEnTeteHostEtrangerEstRefuse(): void
    {
        $client = static::createClient();
        $client->catchExceptions(true);

        $client->request('GET', '/fr', [], [], ['HTTP_HOST' => 'evil.example']);

        $this->assertResponseStatusCodeSame(400, 'Un Host hors de TRUSTED_HOSTS doit être rejeté.');
    }

    public function testCompteListeLesCommandesDuClientUniquement(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $miennes = [$this->commandeSoumise($moi), $this->commandeSoumise($moi)];
        $etrangere = $this->commandeSoumise($autre);

        $client->loginUser($moi);
        $client->request('GET', '/fr/compte');

        $this->assertResponseIsSuccessful();
        foreach ($miennes as $commande) {
            $this->assertSelectorTextContains('.cart-table', $commande->getReference());
            $this->assertSelectorExists('a[href="/fr/commande/'.$commande->getId()->toRfc4122().'"]');
        }
        $this->assertSelectorTextNotContains('body', $etrangere->getReference());
        $this->assertSelectorTextContains('.cart-table', 'En attente de paiement');
    }

    public function testCompteSansCommandeAfficheUnMessage(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $client->loginUser($moi);
        $client->request('GET', '/fr/compte');

        $this->assertSelectorTextContains('body', 'pas encore passé de commande');
    }

    public function testCompteExigeUneConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/compte');

        $this->assertResponseRedirects('/fr/connexion');
    }
}
