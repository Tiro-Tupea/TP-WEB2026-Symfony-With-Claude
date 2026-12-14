<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CsrfAssistant;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaiementTest extends WebTestCase
{
    use CsrfAssistant;

    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;
    use TrouveEntites;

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

    /**
     * Parcours invité complet jusqu'à la redirection vers la passerelle ; retourne [produit, id commande].
     *
     * @return array{0: Product, 1: string}
     */
    private function commanderEnInvite(KernelBrowser $client, int $stock = 10, int $quantite = 2): array
    {
        $produit = ProductFactory::createOne(['stock' => $stock]);
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->set('quantity', $quantite);
        $bouton->call('add');
        $client->catchExceptions(true);

        $client->request('POST', '/fr/commander', ['checkout_form' => [
            'recipientName' => 'Jeanne Martin', 'line1' => 'Rue de la Loi 16', 'line2' => '', 'postalCode' => '1000',
            'city' => 'Bruxelles', 'phone' => '+32 2 123 45 67', 'firstName' => 'Jeanne', 'lastName' => 'Martin',
            'email' => 'jeanne@example.com', '_token' => $this->jetonCsrfValide($client),
        ]]);
        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(1, preg_match('#/paiement/([0-9a-f-]{36})$#', (string) $client->getResponse()->headers->get('Location'), $m), 'La redirection doit viser /paiement/{uuid}.');

        return [$produit, $m[1]];
    }

    /**
     * Envoie le résultat avec un jeton CSRF stateless valide (cookie + champ).
     *
     * @param array<string, mixed> $serveur
     */
    private function envoyer(KernelBrowser $client, string $id, string $resultat, array $serveur = [], ?string $jeton = null): void
    {
        $client->request('POST', \sprintf('/fr/paiement/%s/%s', $id, $resultat), ['_csrf_token' => $jeton ?? $this->jetonCsrfValide($client)], [], $serveur);
    }

    private function stock(Product $produit): int
    {
        $this->em()->clear();

        return $this->trouver(Product::class, $produit->getId())->getStock();
    }

    private function statut(string $id): OrderStatus
    {
        $this->em()->clear();

        return $this->trouver(Order::class, $id)->getStatus();
    }

    public function testCheckoutRedirigeVersLaPasserelleQuiProposeTroisBoutons(): void
    {
        $client = static::createClient();
        [, $id] = $this->commanderEnInvite($client);

        $client->request('GET', '/fr/paiement/'.$id);

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        $this->assertCount(3, $client->getCrawler()->filter('form button'), 'Trois boutons de simulation attendus.');
        $this->assertSelectorTextContains('body', 'Simuler Succès');
        $this->assertSelectorTextContains('body', 'Simuler Échec');
        $this->assertSelectorTextContains('body', 'Simuler Abandon');
    }

    public function testSimulerSuccesPayeLaCommandeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        $client = static::createClient();
        [$produit, $id] = $this->commanderEnInvite($client, 10, 2);

        $this->envoyer($client, $id, 'succes');

        $this->assertResponseRedirects('/fr/commande/'.$id);
        $this->assertEmailCount(1, message: 'L\'email est capturé pendant la requête POST (avant la redirection suivie).');
        $client->followRedirect();
        $this->assertSelectorTextContains('body', 'Payée');
        $this->assertAnySelectorTextContains('.flash-success', 'Paiement accepté');
        $this->assertSelectorNotExists('a[href*="/payer"]', 'Plus de bouton Payer une fois la commande payée.');
        $this->assertSame(8, $this->stock($produit));
    }

    public function testSimulerEchecAfficheUnFlashEtLaisseLeBoutonPayer(): void
    {
        $client = static::createClient();
        [$produit, $id] = $this->commanderEnInvite($client, 10, 2);

        $this->envoyer($client, $id, 'echec');

        $this->assertResponseRedirects('/fr/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-error', 'Paiement refusé');
        $this->assertSelectorExists('a[href="/fr/commande/'.$id.'/payer"]', 'Le bouton Payer doit rester disponible.');
        $this->assertSelectorTextContains('body', 'En attente de paiement');
        $this->assertSame(OrderStatus::PendingPayment, $this->statut($id));
        $this->assertSame(10, $this->stock($produit));
        $this->assertEmailCount(0);
    }

    public function testSimulerAbandonAnnuleLaCommande(): void
    {
        $client = static::createClient();
        [$produit, $id] = $this->commanderEnInvite($client, 10, 2);

        $this->envoyer($client, $id, 'abandon');

        $this->assertResponseRedirects('/fr/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('body', 'Annulée');
        $this->assertSelectorTextContains('.flash-warning', 'abandonné');
        $this->assertSelectorNotExists('a[href*="/payer"]');
        $this->assertSame(OrderStatus::Cancelled, $this->statut($id));
        $this->assertSame(10, $this->stock($produit));
        $this->assertEmailCount(0);
    }

    public function testAutreVisiteurObtientUn404SurLaPasserelleEnGetEtEnPost(): void
    {
        $client = static::createClient();
        [$produit, $id] = $this->commanderEnInvite($client);

        $client->restart();
        $client->request('GET', '/fr/paiement/'.$id);
        $this->assertResponseStatusCodeSame(404, 'GET : un autre visiteur ne doit pas voir la passerelle.');

        $this->envoyer($client, $id, 'succes');
        $this->assertResponseStatusCodeSame(404, 'POST : un autre visiteur ne doit pas pouvoir payer.');

        $this->assertSame(OrderStatus::PendingPayment, $this->statut($id));
        $this->assertSame(10, $this->stock($produit));
    }

    public function testCommandeDejaPayeeRedirigeVersLaCommandeSansRepayer(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[$produit, 2]])->payee()->create();
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($proprietaire);

        $client->request('GET', '/fr/paiement/'.$id);

        $this->assertResponseRedirects('/fr/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'pas en attente de paiement');

        $this->envoyer($client, $id, 'succes');
        $this->assertResponseRedirects('/fr/commande/'.$id);
        $this->assertSame(8, $this->stock($produit), 'Un second succès ne doit pas décrémenter le stock.');
    }

    public function testCsrfAvecOrigineEtrangereEstRefuse(): void
    {
        $client = static::createClient();
        [$produit, $id] = $this->commanderEnInvite($client);

        $this->envoyer($client, $id, 'succes', ['HTTP_REFERER' => 'https://evil.example/', 'HTTP_SEC_FETCH_SITE' => 'cross-site'], $this->jetonCsrfInvalide());

        $this->assertResponseRedirects('/fr/paiement/'.$id, 303);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-error', 'Jeton de sécurité invalide');
        $this->assertSame(OrderStatus::PendingPayment, $this->statut($id));
        $this->assertSame(10, $this->stock($produit));
        $this->assertEmailCount(0);
    }

    public function testResultatInconnuDansLUrlRepondEn404(): void
    {
        $client = static::createClient();
        [, $id] = $this->commanderEnInvite($client);

        $this->envoyer($client, $id, 'rembourse');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame(OrderStatus::PendingPayment, $this->statut($id));
    }

    public function testLaTransitionPayNEstJamaisAppliqueeParUnGet(): void
    {
        $client = static::createClient();
        [$produit, $id] = $this->commanderEnInvite($client);

        foreach (['/fr/paiement/'.$id, '/fr/commande/'.$id.'/payer', '/fr/commande/'.$id, '/fr/paiement/'.$id.'/succes'] as $url) {
            $client->request('GET', $url);
            $this->assertNotSame(OrderStatus::Paid, $this->statut($id), \sprintf('GET %s ne doit pas payer la commande.', $url));
        }
        $this->assertResponseStatusCodeSame(405, 'GET sur l\'URL de résultat : méthode non autorisée.');
        $this->assertSame(10, $this->stock($produit));
        $this->assertEmailCount(0);
    }

    public function testPayerRedirigeVersLaPasserelleSiEnAttente(): void
    {
        $client = static::createClient();
        [, $id] = $this->commanderEnInvite($client);

        $client->request('GET', '/fr/commande/'.$id.'/payer');

        $this->assertResponseRedirects('/fr/paiement/'.$id);
    }

    public function testPayerSurCommandePayeeRedirigeVersLaCommandeAvecUnAvertissement(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->payee()->create();
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($proprietaire);

        $client->request('GET', '/fr/commande/'.$id.'/payer');

        $this->assertResponseRedirects('/fr/commande/'.$id);
        $client->followRedirect();
        $this->assertSelectorTextContains('.flash-warning', 'pas en attente de paiement');
    }

    public function testAdminVoitLaCommandeEnAttenteMaisNePeutPasLaPayerNiLAnnuler(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->soumise()->create();
        $id = $commande->getId()->toRfc4122();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/fr/commande/'.$id);
        $this->assertResponseIsSuccessful('L\'admin peut consulter la commande.');
        $this->assertSelectorNotExists('a[href*="/payer"]', 'Pas de bouton Payer pour l\'admin.');

        $client->request('GET', '/fr/commande/'.$id.'/payer');
        $this->assertResponseRedirects('/fr/commande/'.$id);

        foreach (['succes', 'abandon'] as $resultat) {
            $this->envoyer($client, $id, $resultat);
            $this->assertResponseRedirects('/fr/commande/'.$id);
            $client->followRedirect();
            $this->assertSelectorTextContains('.flash-warning', 'Vous ne pouvez pas payer');
        }
        $this->assertSame(OrderStatus::PendingPayment, $this->statut($id));
        $this->assertEmailCount(0);
    }

    public function testClientProprietaireConnecteVoitLeBoutonPayerEtPeutPayer(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[$produit, 1]])->soumise()->create();
        $id = $commande->getId()->toRfc4122();
        $client->loginUser($proprietaire);

        $client->request('GET', '/fr/commande/'.$id);
        $this->assertSelectorExists('a[href="/fr/commande/'.$id.'/payer"]');

        $this->envoyer($client, $id, 'succes');
        $this->assertSame(OrderStatus::Paid, $this->statut($id));
    }

    public function testLaConnexionOublieLesCommandesDeLaSessionInvite(): void
    {
        $client = static::createClient();
        [, $id] = $this->commanderEnInvite($client);
        $client->request('GET', '/fr/commande/'.$id);
        $this->assertResponseIsSuccessful('Témoin : le visiteur voit sa commande avant la connexion.');
        UserFactory::createOne(['email' => 'autre@example.com']);

        $client->request('POST', '/fr/connexion', [
            '_username' => 'autre@example.com',
            '_password' => UserFactory::MOT_DE_PASSE_DEMO,
            '_csrf_token' => $this->jetonCsrfValide($client, 'authenticate'),
        ]);
        $this->assertResponseRedirects();

        $client->request('GET', '/fr/commande/'.$id);
        $this->assertResponseStatusCodeSame(404, 'Un autre compte ne doit pas hériter de l\'accès invité.');
        $client->request('POST', \sprintf('/fr/paiement/%s/succes', $id), ['_csrf_token' => $this->jetonCsrfValide($client)]);
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame(OrderStatus::PendingPayment, $this->statut($id));
    }

    public function testPasserelleAfficheLeBandeauDeDemonstration(): void
    {
        $client = static::createClient();
        [, $id] = $this->commanderEnInvite($client);

        $client->request('GET', '/fr/paiement/'.$id);

        $this->assertSelectorTextContains('[role="note"]', 'Mode démonstration');
        $this->assertSelectorTextContains('[role="note"]', 'aucun débit réel');
    }

    public function testPayerParUnAutreVisiteurRepondEn404(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->soumise()->create();

        $client->request('GET', '/fr/commande/'.$commande->getId()->toRfc4122().'/payer');

        $this->assertResponseStatusCodeSame(404);
    }
}
