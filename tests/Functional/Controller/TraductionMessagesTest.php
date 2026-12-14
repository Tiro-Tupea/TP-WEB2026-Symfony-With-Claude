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
use App\Repository\UserRepository;
use App\Tests\Support\CsrfAssistant;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lot 4 de l'ADR 0006 : messages produits côté PHP (validation, formulaires, flashs, exceptions affichées,
 * notices et retours des composants Live) rendus dans la langue de l'URL.
 */
final class TraductionMessagesTest extends WebTestCase
{
    use CsrfAssistant;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;
    use TrouveEntites;

    private const MDP_VALIDE = 'Vent-Anche-2026-xq!';

    /** Les limiteurs (connexion, inscription, commande) partagent un cache persistant : on le vide pour isoler chaque test. */
    protected function setUp(): void
    {
        parent::setUp();
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function ajouterAuPanier(KernelBrowser $client, Product $produit, int $quantite = 1): void
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        if (1 !== $quantite) {
            $bouton->set('quantity', $quantite);
        }
        $bouton->call('add');
        $client->catchExceptions(true);
    }

    /** @param array<string, mixed> $surcharge */
    private function soumettreCheckout(KernelBrowser $client, string $locale, array $surcharge = []): void
    {
        $champs = array_replace([
            'recipientName' => 'Jeanne Martin', 'line1' => 'Rue de la Loi 16', 'line2' => '', 'postalCode' => '1000',
            'city' => 'Bruxelles', 'phone' => '+32 2 123 45 67', 'firstName' => 'Jeanne', 'lastName' => 'Martin',
            'email' => 'jeanne@example.com', '_token' => $this->jetonCsrfValide($client),
        ], $surcharge);
        $client->request('POST', '/'.$locale.'/commander', ['checkout_form' => $champs]);
    }

    /** @param array<string, mixed> $surcharge */
    private function inscrire(KernelBrowser $client, string $locale, array $surcharge = []): void
    {
        $champs = array_replace_recursive([
            'firstName' => 'Jean', 'lastName' => 'Dupont', 'email' => 'jean@example.com',
            'plainPassword' => ['first' => self::MDP_VALIDE, 'second' => self::MDP_VALIDE],
            '_token' => $this->jetonCsrfValide($client),
        ], $surcharge);
        $client->request('POST', '/'.$locale.'/inscription', ['registration_form' => $champs]);
    }

    /** @return array{0: User, 1: Product, 2: string} */
    private function commandeEnAttente(KernelBrowser $client, int $stock = 10): array
    {
        $proprietaire = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => $stock]);
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[$produit, 2]])->soumise()->create();
        $client->loginUser($proprietaire);

        return [$proprietaire, $produit, $commande->getId()->toRfc4122()];
    }

    private function payer(KernelBrowser $client, string $locale, string $id, string $resultat, ?string $jeton = null): void
    {
        $client->request('POST', \sprintf('/%s/paiement/%s/%s', $locale, $id, $resultat), ['_csrf_token' => $jeton ?? $this->jetonCsrfValide($client)]);
    }

    // --- Checkout : validation et libellés -------------------------------------------------------------------------

    public function testCheckoutInviteInvalideAffichesLesErreursEtLesLibellesEnAnglais(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $this->soumettreCheckout($client, 'en', ['email' => '', 'postalCode' => '0999', 'line1' => 'Voir http://spam.example', 'firstName' => '']);

        $this->assertResponseStatusCodeSame(422);
        $corps = $client->getCrawler()->filter('body')->text();
        foreach (['Email is required.', 'First name is required.', 'A Belgian postal code must have 4 digits (1000 to 9999).', 'This field may not contain links, email addresses or tags'] as $attendu) {
            $this->assertStringContainsString($attendu, $corps, 'Erreur anglaise attendue : '.$attendu);
        }
        foreach (['First name', 'Last name', 'Email address', 'Recipient name', 'Address (street and number)', 'Postal code', 'City', 'Phone (optional)'] as $libelle) {
            $this->assertStringContainsString($libelle, $corps, 'Libellé de formulaire anglais attendu : '.$libelle);
        }
        foreach (['obligatoire', 'Le code postal belge', 'Prénom', 'Adresse électronique', 'Ville'] as $francais) {
            $this->assertStringNotContainsString($francais, $corps, 'Texte français résiduel : '.$francais);
        }
    }

    public function testCheckoutInviteInvalideGardeLesTextesFrancaisSousFr(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $this->soumettreCheckout($client, 'fr', ['email' => '', 'postalCode' => '0999', 'firstName' => '']);

        $this->assertResponseStatusCodeSame(422);
        $corps = $client->getCrawler()->filter('body')->text();
        foreach (['L\'email est obligatoire.', 'Le prénom est obligatoire.', 'Le code postal belge doit comporter 4 chiffres', 'Prénom', 'Ville'] as $attendu) {
            $this->assertStringContainsString($attendu, $corps, 'Texte français historique attendu : '.$attendu);
        }
        $this->assertStringNotContainsString('Email is required.', $corps);
    }

    public function testFlashCheckoutPanierVideEnAnglais(): void
    {
        $client = static::createClient();

        $client->request('GET', '/en/commander');

        $this->assertResponseRedirects('/en/panier');
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'Your cart is empty.');
    }

    public function testFlashCheckoutPanierModifieAvecNoticeEnAnglais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Saxhorn']);
        $this->ajouterAuPanier($client, $produit, 4);
        $gere = $this->trouver(Product::class, $produit->getId());
        $gere->setStock(1);
        $this->em()->flush();

        $this->soumettreCheckout($client, 'en');

        $this->assertResponseRedirects('/en/panier');
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'The quantity of "Saxhorn" has been reduced to 1 (available stock).');
    }

    public function testFlashCheckoutReussiEnAnglais(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $this->soumettreCheckout($client, 'en');

        $this->assertResponseStatusCodeSame(303);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-success', 'placed.');
        $this->assertSelectorTextContains('.flash-success', 'Order CMD-');
    }

    public function testFlashCheckoutLimiteEnAnglais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 100]);

        for ($i = 1; $i <= 11; ++$i) {
            $this->ajouterAuPanier($client, $produit);
            $this->soumettreCheckout($client, 'en', ['email' => \sprintf('client%d@example.com', $i)]);
        }

        $this->assertResponseStatusCodeSame(429);
        $this->assertSelectorTextContains('.flash-error', 'Too many orders in a short time. Please try again later.');
    }

    // --- Inscription -----------------------------------------------------------------------------------------------

    public function testInscriptionInvalideEnAnglais(): void
    {
        $client = static::createClient();

        $this->inscrire($client, 'en', ['firstName' => '', 'plainPassword' => ['second' => 'Autre-Mdp-2026-zz!']]);

        $this->assertResponseStatusCodeSame(422);
        $corps = $client->getCrawler()->filter('body')->text();
        $this->assertStringContainsString('First name is required.', $corps);
        $this->assertStringContainsString('The two passwords must match.', $corps);
        $this->assertStringContainsString('Confirm password', $corps);
        $this->assertStringContainsString('Password (12 characters minimum)', $corps);
        $this->assertStringNotContainsString('Les deux mots de passe', $corps);
        $this->assertSame(0, static::getContainer()->get(UserRepository::class)->count([]));
    }

    public function testInscriptionMotDePasseTropCourtEnAnglais(): void
    {
        $client = static::createClient();

        $this->inscrire($client, 'en', ['plainPassword' => ['first' => 'court', 'second' => 'court']]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'The password must be at least 12 characters long.');
    }

    public function testInscriptionEmailDejaUtiliseEnAnglaisEtEnFrancais(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'jean@example.com']);

        $this->inscrire($client, 'en');
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'This email is already in use.');

        $this->inscrire($client, 'fr');
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'Cet email est déjà utilisé.');
        $this->assertSelectorTextNotContains('body', 'already in use');
    }

    public function testInscriptionReussieAfficheLeFlashDeBienvenueEnAnglais(): void
    {
        $client = static::createClient();

        $this->inscrire($client, 'en');

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-success', 'Welcome, Jean! Your account has been created.');
    }

    public function testInscriptionLimiteeEnAnglais(): void
    {
        $client = static::createClient();
        for ($i = 1; $i <= 5; ++$i) {
            $this->inscrire($client, 'en', ['email' => "u$i@example.com", 'plainPassword' => ['second' => 'Autre-Mdp-2026-zz!']]);
        }

        $this->inscrire($client, 'en', ['email' => 'sixieme@example.com']);

        $this->assertResponseStatusCodeSame(429);
        $this->assertSelectorTextContains('.flash-error', 'Too many sign-up attempts. Please try again later.');
    }

    // --- Panier et composants Live ---------------------------------------------------------------------------------

    public function testNoticeDeQuantiteReduiteEnAnglaisDansLeComposantLive(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Basson']);
        $this->ajouterAuPanier($client, $produit, 4);
        $gere = $this->trouver(Product::class, $produit->getId());
        $gere->setStock(2);
        $this->em()->flush();

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->setRouteLocale('en');
        $html = (string) $panier->render();

        $this->assertStringContainsString('The quantity of &quot;Basson&quot; has been reduced to 2 (available stock).', $html);
        $this->assertStringNotContainsString('a été ramenée', $html);
    }

    public function testNoticeDeProduitRetireEnAnglaisDansLeComposantLive(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Basson']);
        $this->ajouterAuPanier($client, $produit);
        $this->trouver(Product::class, $produit->getId())->setIsActive(false);
        $this->em()->flush();

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->setRouteLocale('en');
        $html = (string) $panier->render();

        $this->assertStringContainsString('is no longer available and has been removed from your cart.', $html);
        $this->assertStringContainsString('Your cart is empty.', $html);
    }

    public function testErreurDeQuantitePlafonneeEnAnglaisEtEnFrancais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 2]);
        $this->ajouterAuPanier($client, $produit, 2);
        $id = $produit->getId()->toRfc4122();

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->setRouteLocale('en');
        $this->assertStringContainsString('Quantity limited to 2 (available stock).', (string) $panier->call('increment', ['productId' => $id])->response()->getContent());

        $panierFr = $this->createLiveComponent('CartLiveComponent', [], $client);
        $this->assertStringContainsString('Quantité limitée à 2', (string) $panierFr->call('increment', ['productId' => $id])->response()->getContent());
    }

    public function testErreurDeProduitInconnuTraduiteEnAnglaisDansLeComposantLive(): void
    {
        $client = static::createClient();
        $this->ajouterAuPanier($client, ProductFactory::createOne(['stock' => 5]));

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->setRouteLocale('en');
        $html = (string) $panier->call('increment', ['productId' => 'pas-un-uuid'])->response()->getContent();

        $this->assertStringContainsString('Unknown product.', $html);
        $this->assertStringNotContainsString('Produit inconnu', $html);
    }

    public function testRetourDeLAjoutAuPanierEnAnglais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 3]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->setRouteLocale('en');
        $this->assertStringContainsString('Added to cart.', (string) $bouton->call('add')->response()->getContent());

        $bouton->set('quantity', 8);
        $html = (string) $bouton->call('add')->response()->getContent();
        $this->assertStringContainsString('Added to cart. Quantity limited to 3 (available stock).', $html);
        $this->assertStringNotContainsString('Ajouté au panier', $html);
    }

    public function testRetourDeLAjoutAuPanierPlafonneEnFrancais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 3]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->set('quantity', 8);

        $this->assertStringContainsString('Ajouté au panier. Quantité limitée à 3 (stock disponible).', (string) $bouton->call('add')->response()->getContent());
    }

    // --- Paiement factice ------------------------------------------------------------------------------------------

    public function testPaiementSuccesEnAnglais(): void
    {
        $client = static::createClient();
        [, , $id] = $this->commandeEnAttente($client);

        $this->payer($client, 'en', $id, 'succes');

        $this->assertResponseRedirects('/en/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-success', 'Payment accepted: order CMD-');
        $this->assertSelectorTextContains('.flash-success', 'A confirmation email has been sent to you.');
        $this->assertSelectorTextContains('body', 'Paid');
    }

    public function testPaiementEchecEnAnglais(): void
    {
        $client = static::createClient();
        [, , $id] = $this->commandeEnAttente($client);

        $this->payer($client, 'en', $id, 'echec');

        $this->assertResponseRedirects('/en/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-error', 'Payment declined: insufficient funds. You can try again.');
        $this->assertSelectorTextContains('body', 'Awaiting payment');
    }

    public function testPaiementAbandonEnAnglais(): void
    {
        $client = static::createClient();
        [, , $id] = $this->commandeEnAttente($client);

        $this->payer($client, 'en', $id, 'abandon');

        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'Payment abandoned: order CMD-');
        $this->assertSelectorTextContains('.flash-warning', 'has been cancelled.');
        $this->assertSelectorTextContains('body', 'Cancelled');
    }

    public function testPaiementCsrfInvalideEnAnglais(): void
    {
        $client = static::createClient();
        [, , $id] = $this->commandeEnAttente($client);

        $this->payer($client, 'en', $id, 'succes', $this->jetonCsrfInvalide());

        $this->assertResponseRedirects('/en/paiement/'.$id, 303);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-error', 'Invalid security token, please try again.');
    }

    public function testPaiementCommandeDejaPayeeAfficheLeStatutTraduitEnAnglais(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->payee()->create();
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($proprietaire);

        $client->request('GET', '/en/paiement/'.$id);

        $this->assertResponseRedirects('/en/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', \sprintf('Order %s is not awaiting payment (status: Paid).', $commande->getReference()));

        $client->request('GET', '/fr/paiement/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', \sprintf('La commande %s n\'est pas en attente de paiement (statut : Payée).', $commande->getReference()));
    }

    public function testPayerUneCommandeDejaPayeeEnAnglais(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->payee()->create();
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($proprietaire);

        $client->request('GET', '/en/commande/'.$id.'/payer');

        $this->assertResponseRedirects('/en/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'This order is not awaiting payment.');
    }

    public function testAdminNePeutPasPayerEnAnglais(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->soumise()->create();
        $id = $commande->getId()->toRfc4122();
        $client->loginUser(UserFactory::new()->admin()->create());

        $this->payer($client, 'en', $id, 'succes');

        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', \sprintf('You cannot pay for order %s.', $commande->getReference()));
    }

    public function testPaiementStockInsuffisantAuMomentDuPaiementEnAnglais(): void
    {
        $client = static::createClient();
        [, $produit, $id] = $this->commandeEnAttente($client, 10);
        $gere = $this->trouver(Product::class, $produit->getId());
        $gere->setStock(0);
        $this->em()->flush();

        $this->payer($client, 'en', $id, 'succes');

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-error', 'Insufficient stock for "'.$produit->getName().'": the payment was not processed.');
        $this->em()->clear();
        $this->assertSame(OrderStatus::PendingPayment, $this->trouver(Order::class, $id)->getStatus());
    }

    // --- Connexion limitée -----------------------------------------------------------------------------------------

    public function testMessageDeConnexionLimiteeEnAnglais(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'cible@example.com']);

        for ($i = 0; $i < 6; ++$i) {
            $client->request('POST', '/en/connexion', [
                '_username' => 'cible@example.com',
                '_password' => 'mauvais-'.$i,
                '_csrf_token' => $this->jetonCsrfValide($client, 'authenticate'),
            ]);
        }
        $this->assertResponseRedirects('/en/connexion');
        $client->followRedirect();

        $this->assertSelectorTextContains('.flash-error', 'Too many failed login attempts');
        $this->assertSelectorTextNotContains('.flash-error', 'Trop de tentatives');
    }
}
