<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartTest extends WebTestCase
{
    use Factories;

    use InteractsWithLiveComponents;
    use ResetDatabase;
    use TrouveEntites;

    private function ajouter(KernelBrowser $client, Product $produit, int $quantite = 1): string
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        if (1 !== $quantite) {
            $bouton->set('quantity', $quantite);
        }
        $bouton->call('add');

        return (string) $bouton->response()->getContent();
    }

    /** Le noyau est réamorcé entre deux requêtes du client : on repasse par l'EntityManager courant. */
    private function desactiver(Product $produit): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->trouver(Product::class, $produit->getId())->setIsActive(false);
        $em->flush();
    }

    public function testPanierVideAfficheUnMessageSansLienCommander(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/panier');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Votre panier est vide.');
        $this->assertSelectorNotExists('a[href="/fr/commander"]');
    }

    public function testPageDuCatalogueSansPanierNePosePasDeCookieDeSession(): void
    {
        $client = static::createClient();
        ProductFactory::createOne();

        foreach (['/fr', '/fr/catalogue', '/fr/panier'] as $url) {
            $client->request('GET', $url);
            $this->assertResponseIsSuccessful();
            $this->assertCount(0, $client->getResponse()->headers->getCookies(), \sprintf('« %s » ne doit poser aucun cookie à un visiteur sans panier.', $url));
        }
    }

    public function testAjoutDepuisLaFicheProduitAlimenteLePanier(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Clarinette Sib', 'priceInCents' => 1999, 'stock' => 10]);

        $html = $this->ajouter($client, $produit, 2);

        $this->assertStringContainsString('Ajouté au panier.', $html);
        $client->request('GET', '/fr/panier');
        $this->assertSelectorTextContains('.cart-table', 'Clarinette Sib');
        $this->assertSelectorTextContains('.cart-totals', "39,98\u{00A0}€");
        $this->assertSelectorTextContains('.cart-totals', "9,90\u{00A0}€");
        $this->assertSelectorTextContains('.cart-total-value', "49,88\u{00A0}€");
        $this->assertSelectorExists('a[href="/fr/commander"]');
    }

    public function testAjoutAuDelaDuStockEstPlafonneAvecMessage(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 3]);

        $html = $this->ajouter($client, $produit, 8);

        $this->assertStringContainsString('Quantité limitée à 3', $html);
        $client->request('GET', '/fr/panier');
        $this->assertSelectorTextContains('.cart-qty', '3');
    }

    public function testAjoutDUnProduitEnRuptureAfficheLeBoutonDesactive(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);

        $rendu = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client)->render();

        $this->assertStringContainsString('Rupture de stock', (string) $rendu);
    }

    public function testAjoutDUnProduitDevenuInactifAfficheLErreur(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Hautbois']);
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->render();
        $this->desactiver($produit);

        $html = (string) $bouton->call('add')->response()->getContent();

        $this->assertStringContainsString('pas disponible', $html);
        $client->request('GET', '/fr/panier');
        $this->assertSelectorTextContains('body', 'Votre panier est vide.');
    }

    public function testAjoutEmetLEvenementCartUpdated(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->call('add');

        $this->assertComponentEmitEvent($bouton, 'cart:updated');
    }

    public function testIncrementDecrementEtRetraitDansLeComposantPanier(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Flûte', 'priceInCents' => 2500, 'stock' => 10]);
        $id = $produit->getId()->toRfc4122();
        $this->ajouter($client, $produit);

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $html = (string) $panier->call('increment', ['productId' => $id])->response()->getContent();
        $this->assertStringContainsString("50,00\u{00A0}€", $html, '2 x 25,00 EUR.');

        $html = (string) $panier->call('increment', ['productId' => $id])->response()->getContent();
        $this->assertStringContainsString("75,00\u{00A0}€", $html);

        $html = (string) $panier->call('decrement', ['productId' => $id])->response()->getContent();
        $this->assertStringContainsString("50,00\u{00A0}€", $html);
        $this->assertComponentEmitEvent($panier, 'cart:updated');

        $html = (string) $panier->call('remove', ['productId' => $id])->response()->getContent();
        $this->assertStringContainsString('Votre panier est vide.', $html);
    }

    public function testDecrementerALUnRetireLaLigne(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->ajouter($client, $produit);

        $html = (string) $this->createLiveComponent('CartLiveComponent', [], $client)
            ->call('decrement', ['productId' => $produit->getId()->toRfc4122()])
            ->response()->getContent();

        $this->assertStringContainsString('Votre panier est vide.', $html);
    }

    public function testIncrementAuStockMaximumAfficheLeMessageDeLimite(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 2]);
        $this->ajouter($client, $produit, 2);

        $html = (string) $this->createLiveComponent('CartLiveComponent', [], $client)
            ->call('increment', ['productId' => $produit->getId()->toRfc4122()])
            ->response()->getContent();

        $this->assertStringContainsString('Quantité limitée à 2', $html);
    }

    public function testIdentifiantInvalideAfficheUneErreurSansPlanter(): void
    {
        $client = static::createClient();
        $this->ajouter($client, ProductFactory::createOne(['stock' => 5]));

        $html = (string) $this->createLiveComponent('CartLiveComponent', [], $client)
            ->call('increment', ['productId' => 'pas-un-uuid'])
            ->response()->getContent();

        $this->assertStringContainsString('Produit inconnu.', $html);
    }

    public function testViderLePanier(): void
    {
        $client = static::createClient();
        $this->ajouter($client, ProductFactory::createOne(['stock' => 5]));

        $html = (string) $this->createLiveComponent('CartLiveComponent', [], $client)->call('clear')->response()->getContent();

        $this->assertStringContainsString('Votre panier est vide.', $html);
    }

    public function testLePanierAfficheUneNoticeQuandLeProduitDisparait(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Basson']);
        $this->ajouter($client, $produit);
        $this->desactiver($produit);

        $client->request('GET', '/fr/panier');

        $this->assertSelectorTextContains('.flash-warning', 'retiré de votre panier');
        $this->assertSelectorTextContains('body', 'Votre panier est vide.');
    }

    public function testBadgeAffichePuisMetAJourLeNombreDArticles(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10]);

        $badge = $this->createLiveComponent('CartBadgeComponent', [], $client);
        $this->assertStringNotContainsString('cart-badge"', $badge->render()->toString(), 'Pas de badge pour un panier vide.');

        $this->ajouter($client, $produit, 3);
        $badge = $this->createLiveComponent('CartBadgeComponent', [], $client);
        $badge->emit('cart:updated');

        $this->assertStringContainsString('3 article(s) dans le panier', (string) $badge->response()->getContent());
    }

    public function testLeBadgeDuHeaderReflèteLePanierSurToutesLesPages(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->ajouter($client, $produit, 2);

        $client->request('GET', '/fr/catalogue');

        $this->assertSelectorTextContains('.user-nav .cart-badge', '2');
    }
}
