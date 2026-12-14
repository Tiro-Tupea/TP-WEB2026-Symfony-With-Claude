<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Back-office commandes : lecture seule, actions selon le statut, transitions ship/cancel/refund en POST + CSRF,
 * email d'expédition.
 */
final class CommandeAdminTest extends WebTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function connecterAdmin(KernelBrowser $client): void
    {
        $client->loginUser(UserFactory::new()->admin()->create());
    }

    /** @param string $etat soumise|annulee|payee|expediee, ou « panier » */
    /**
     * @param array<string, mixed> $attributs
     */
    private function commande(string $etat, ?Product $produit = null, int $quantite = 1, array $attributs = []): Order
    {
        $fabrique = OrderFactory::new()->with($attributs)->avecLignes([[$produit ?? ProductFactory::createOne(['stock' => 20]), $quantite]]);

        return ('panier' === $etat ? $fabrique : $fabrique->$etat())->create();
    }

    private function statut(Order $commande): OrderStatus
    {
        $this->em()->clear();

        return $this->trouver(Order::class, $commande->getId())->getStatus();
    }

    private function stock(Product $produit): int
    {
        $this->em()->clear();

        return $this->trouver(Product::class, $produit->getId())->getStock();
    }

    /** Jeton CSRF de transition lu dans le premier formulaire de transition de la page détail. */
    private function jetonDepuisLeDetail(KernelBrowser $client, Order $commande): string
    {
        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        $this->assertResponseIsSuccessful();
        $jeton = $crawler->filter('form[action*="/transition/"] input[name="_token"]')->first()->attr('value');
        $this->assertNotEmpty($jeton, 'La page détail doit porter un jeton de transition.');

        return $jeton;
    }

    private function transitionner(KernelBrowser $client, Order $commande, string $transition, string $jeton): void
    {
        $client->request('POST', \sprintf('/admin/order/%s/transition/%s', $commande->getId()->toRfc4122(), $transition), ['_token' => $jeton]);
    }

    // --------------------------------------------------------------- lecture seule

    public function testCreationEditionEtSuppressionDeCommandeSontInterditesEn403(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('soumise');
        $id = $commande->getId()->toRfc4122();

        $client->request('GET', '/admin/order/new');
        $this->assertResponseStatusCodeSame(403, 'Création de commande interdite.');

        $client->request('GET', '/admin/order/'.$id.'/edit');
        $this->assertResponseStatusCodeSame(403, 'Édition de commande interdite.');

        $client->request('POST', '/admin/order/'.$id.'/edit', ['Order' => ['status' => 'paid']]);
        $this->assertResponseStatusCodeSame(403, 'Le statut ne doit jamais être modifiable par formulaire.');

        $client->request('POST', '/admin/order/'.$id.'/delete', ['token' => 'x']);
        $this->assertResponseStatusCodeSame(403, 'Suppression de commande interdite.');

        $this->assertSame(OrderStatus::PendingPayment, $this->statut($commande));
    }

    public function testLeDetailAfficheLesLignesSnapshotEtLesTotauxEnEuros(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['name' => 'Clarinette Sib', 'priceInCents' => 1999, 'stock' => 20]);
        $commande = $this->commande('soumise', $produit, 2);

        // Le produit change après l'achat : le snapshot de la commande doit rester figé.
        $this->em()->clear();
        $this->trouver(Product::class, $produit->getId())->setName('Nom modifié')->setPriceInCents(9999);
        $this->em()->flush();

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Clarinette Sib');
        $this->assertSelectorTextNotContains('body', 'Nom modifié');
        $this->assertSelectorTextContains('body', '19,99');
        $this->assertSelectorTextContains('body', '39,98', 'Sous-total : 2 x 19,99 EUR.');
        $this->assertSelectorTextContains('body', '9,90', 'Frais de port : forfait 990 centimes.');
        $this->assertSelectorTextContains('body', '49,88', 'Total TTC : 3998 + 990 centimes.');
        $this->assertSelectorTextContains('body', $commande->getReference());
    }

    // ---------------------------------------------------- actions selon le statut

    /** @return iterable<string, array{0: string, 1: list<string>}> */
    public static function actionsParStatut(): iterable
    {
        yield 'payée : expédier et rembourser' => ['payee', ['ship', 'refund']];
        yield 'en attente : annuler seulement' => ['soumise', ['cancel']];
        yield 'expédiée : rembourser seulement' => ['expediee', ['refund']];
        yield 'annulée : aucune action' => ['annulee', []];
    }

    /** @param list<string> $attendues */
    #[DataProvider('actionsParStatut')]
    public function testLesActionsAfficheesSelonLeStatut(string $etat, array $attendues): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande($etat);

        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        $this->assertResponseIsSuccessful();
        foreach (['ship', 'cancel', 'refund'] as $transition) {
            $this->assertCount(
                \in_array($transition, $attendues, true) ? 1 : 0,
                $crawler->filter('form[action$="/transition/'.$transition.'"]'),
                \sprintf('Action « %s » pour une commande à l\'état %s.', $transition, $etat),
            );
        }
        $this->assertCount(0, $crawler->filter('form[action*="/transition/pay"], form[action*="/transition/submit"]'), 'Jamais d\'action « payer ».');
    }

    public function testCommandeRembourseeNAfficheAucuneAction(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('payee');
        $jeton = $this->jetonDepuisLeDetail($client, $commande);
        $this->transitionner($client, $commande, 'refund', $jeton);

        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        $this->assertSame(OrderStatus::Refunded, $this->statut($commande));
        $this->assertCount(0, $crawler->filter('form[action*="/transition/"]'), 'Aucune action sur une commande remboursée.');
    }

    // ------------------------------------------------------------------ transitions

    public function testExpedierUneCommandePayeeAvecJetonValideLaPasseEnExpedieeAvecUnMessage(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('payee');
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'ship', $jeton);

        $this->assertResponseRedirects('/admin/order/'.$commande->getId()->toRfc4122(), null, 'Retour au détail de la commande.');
        $client->followRedirect();
        $this->assertSelectorTextContains('body', 'appliquée');
        $this->assertSame(OrderStatus::Shipped, $this->statut($commande));
    }

    public function testJetonInvalideLaisseLaCommandeInchangee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('payee');

        $this->transitionner($client, $commande, 'ship', 'jeton-invalide');

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertSelectorTextContains('body', 'Jeton de sécurité invalide');
        $this->assertSame(OrderStatus::Paid, $this->statut($commande));
        $this->assertEmailCount(0);
    }

    public function testTransitionSansJetonLaisseLaCommandeInchangee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('payee');

        $client->request('POST', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/ship');

        $this->assertResponseRedirects();
        $this->assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testTransitionEnGetRepondEn405(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('payee');

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122().'/transition/ship');

        $this->assertResponseStatusCodeSame(405);
        $this->assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testLaTransitionPayRepondEn404MemeAvecUnJetonValide(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 20]);
        $commande = $this->commande('soumise', $produit);
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'pay', $jeton);

        $this->assertResponseStatusCodeSame(404, 'Le paiement manuel n\'est pas exposé (liste blanche de la route).');
        $this->assertSame(OrderStatus::PendingPayment, $this->statut($commande));
        $this->assertSame(20, $this->stock($produit), 'Le stock ne doit pas être décrémenté.');
    }

    public function testExpedierUneCommandeEnAttenteAfficheUneErreurEtLaLaisseInchangee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('soumise');
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'ship', $jeton);

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertSelectorTextContains('body', 'Impossible d\'appliquer');
        $this->assertSame(OrderStatus::PendingPayment, $this->statut($commande));
        $this->assertEmailCount(0);
    }

    public function testUtilisateurSimpleNePeutPasAppliquerUneTransition(): void
    {
        $client = static::createClient();
        $commande = $this->commande('payee');
        $client->loginUser(UserFactory::createOne());

        $this->transitionner($client, $commande, 'ship', 'peu-importe');

        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testRembourserNeRemetPasLeStockEnVente(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commande = $this->commande('payee', $produit, 3);
        $this->assertSame(7, $this->stock($produit));
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'refund', $jeton);

        $this->assertSame(OrderStatus::Refunded, $this->statut($commande));
        $this->assertSame(7, $this->stock($produit), 'Aucune remise en stock automatique au remboursement.');
    }

    public function testAnnulerUneCommandeEnAttenteNeToucheAuStock(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commande = $this->commande('soumise', $produit, 3);
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'cancel', $jeton);

        $this->assertSame(OrderStatus::Cancelled, $this->statut($commande));
        $this->assertSame(10, $this->stock($produit));
    }

    // ------------------------------------------------------------ email d'expédition

    public function testExpedierEnvoieExactementUnEmailAuClientAvecSujetEtReference(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('payee', null, 1, ['email' => 'jeanne@example.com', 'firstName' => 'Jeanne', 'lastName' => 'Martin']);
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'ship', $jeton);

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'jeanne@example.com');
        $this->assertEmailSubjectContains($email, \sprintf('Votre commande %s a été expédiée', $commande->getReference()));
        $this->assertEmailTextBodyContains($email, $commande->getReference());
        $this->assertEmailHtmlBodyContains($email, $commande->getReference());
    }

    public function testEmailDExpeditionContientUnLienSigneDeSuiviPourUnInvite(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('payee', null, 1, ['email' => 'invite@example.com']);
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'ship', $jeton);

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailTextBodyContains($email, '/fr/commande/'.$commande->getId()->toRfc4122().'/suivi');
        $this->assertEmailTextBodyContains($email, '_hash=');
        $this->assertEmailHtmlBodyContains($email, '/suivi');
    }

    public function testEmailDExpeditionSansLienDeSuiviPourUnClientConnecte(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $acheteur = UserFactory::createOne(['email' => 'paul@example.com']);
        $commande = OrderFactory::new()->pour($acheteur)->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();
        $jeton = $this->jetonDepuisLeDetail($client, $commande);

        $this->transitionner($client, $commande, 'ship', $jeton);

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'paul@example.com');
        $this->assertStringNotContainsString('/suivi', (string) $email->getTextBody());
        $this->assertStringNotContainsString('/suivi', (string) $email->getHtmlBody());
    }

    public function testAnnulerEtRembourserNEnvoientPasDEmailDExpedition(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $enAttente = $this->commande('soumise');
        $payee = $this->commande('payee');

        $this->transitionner($client, $enAttente, 'cancel', $this->jetonDepuisLeDetail($client, $enAttente));
        $this->assertSame(OrderStatus::Cancelled, $this->statut($enAttente));
        $this->assertEmailCount(0, message: 'L\'annulation n\'envoie pas d\'email.');

        $this->transitionner($client, $payee, 'refund', $this->jetonDepuisLeDetail($client, $payee));
        $this->assertSame(OrderStatus::Refunded, $this->statut($payee));
        $this->assertEmailCount(0, message: 'Le remboursement n\'envoie pas d\'email d\'expédition.');
    }
}
