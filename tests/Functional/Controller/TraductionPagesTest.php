<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Product;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lot 3 de l'ADR 0006 : pages publiques rendues en anglais (domaine « messages »).
 * Hors périmètre (lot 4) : flashs, messages Live produits en PHP, erreurs de validation, FormTypes.
 */
final class TraductionPagesTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const META_EN = 'Souffle & Anche: wind instruments for enthusiasts, woodwind and brass, delivered across Belgium, VAT included.';
    private const META_ACCUEIL_EN = 'A carefully chosen selection of flutes, clarinets, saxophones and brass. Delivery throughout Belgium, VAT included.';

    private function ajouter(KernelBrowser $client, Product $produit, int $quantite = 1): void
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        if (1 !== $quantite) {
            $bouton->set('quantity', $quantite);
        }
        $bouton->call('add');
    }

    /**
     * @param list<string> $absentsFr
     */
    private function verifierPageAnglaise(Crawler $page, string $titre, string $libelleEn, array $absentsFr, string $metaAttendue = self::META_EN): void
    {
        $this->assertResponseIsSuccessful();
        $this->assertPageTitleContains($titre, 'Le titre de la page doit être celui de la locale en.');
        $this->assertSame('en', $page->filter('html')->attr('lang'));
        $this->assertStringContainsString($libelleEn, $page->filter('body')->text(), 'Libellé anglais attendu : '.$libelleEn);
        $meta = $page->filter('meta[name="description"]');
        $this->assertCount(1, $meta, 'La balise meta description doit être présente.');
        $this->assertSame($metaAttendue, $meta->attr('content'), 'La meta description doit être celle de la locale en.');
        $corps = $page->filter('body')->text();
        foreach ($absentsFr as $texte) {
            $this->assertStringNotContainsString($texte, $corps, 'Texte français résiduel dans la page anglaise : '.$texte);
        }
    }

    public function testAccueilEnAnglais(): void
    {
        $client = static::createClient();
        ProductFactory::createOne();

        $page = $client->request('GET', '/en');

        $this->verifierPageAnglaise($page, 'Wind instruments', 'The art of', ['Nos catégories', 'Nouveautés', 'Parcourir le catalogue', 'Aller au contenu', 'Connexion'], self::META_ACCUEIL_EN);
        $this->assertStringContainsString('Browse the catalogue', $page->text());
    }

    public function testCatalogueEnAnglais(): void
    {
        $client = static::createClient();
        ProductFactory::createOne();

        $page = $client->request('GET', '/en/catalogue');

        $this->verifierPageAnglaise($page, 'Catalogue', 'Sort by', ['Trier par', 'Appliquer', 'Rechercher', 'Tout le catalogue', 'Filtrer par catégorie']);
        $this->assertStringContainsString('Full catalogue', $page->text());
    }

    public function testFicheProduitEnAnglais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10]);

        $page = $client->request('GET', '/en/catalogue/'.$produit->getId()->toRfc4122());

        $this->verifierPageAnglaise($page, $produit->getName(), 'In stock', ['En stock', 'Ajouter au panier', 'Quantité']);
        $this->assertStringContainsString('Add to cart', $page->text());
    }

    public function testPanierVideEnAnglais(): void
    {
        $client = static::createClient();

        $page = $client->request('GET', '/en/panier');

        $this->verifierPageAnglaise($page, 'Cart', 'Your cart is empty.', ['Votre panier est vide', 'Votre panier', 'Parcourir le catalogue']);
        $this->assertStringContainsString('Browse the catalogue', $page->text());
    }

    public function testPanierNonVideEnAnglais(): void
    {
        $client = static::createClient();
        $this->ajouter($client, ProductFactory::createOne(['stock' => 10, 'priceInCents' => 2500]));

        $page = $client->request('GET', '/en/panier');

        $this->verifierPageAnglaise($page, 'Cart', 'Shipping (Belgium)', ['Livraison', 'Sous-total', 'Vider le panier', 'Commander', 'Retirer', 'Total TTC']);
        $this->assertStringContainsString('Total incl. VAT', $page->text());
        $this->assertStringContainsString('Empty cart', $page->text());
        $this->assertStringContainsString('Check out', $page->text());
    }

    public function testConnexionEnAnglais(): void
    {
        $client = static::createClient();

        $page = $client->request('GET', '/en/connexion');

        $this->verifierPageAnglaise($page, 'Log in', 'No account yet?', ['Pas encore de compte', 'Se souvenir de moi', 'Se connecter', 'Créer un compte']);
        $this->assertStringContainsString('Remember me', $page->text());
    }

    public function testInscriptionEnAnglais(): void
    {
        $client = static::createClient();

        $page = $client->request('GET', '/en/inscription');

        $this->verifierPageAnglaise($page, 'Sign up', 'Create an account', ['Déjà inscrit', 'Créer mon compte', 'Créer un compte']);
        $this->assertStringContainsString('Create my account', $page->text());
    }

    public function testCompteConnecteEnAnglaisAvecEnumsEtDates(): void
    {
        $client = static::createClient();
        $client->loginUser($user = UserFactory::createOne());
        OrderFactory::new()->pour($user)->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();

        $page = $client->request('GET', '/en/compte');

        $this->verifierPageAnglaise($page, 'My account', 'My orders', ['Mes commandes', 'Prénom', 'Compte créé le', 'En attente de paiement', 'Déconnexion']);
        $corps = $page->filter('body')->text();
        $this->assertStringContainsString('Account created on', $corps);
        $this->assertStringContainsString('Awaiting payment', $corps, 'Le statut doit être traduit via enum.order_status.');
        $this->assertStringContainsString('Log out', $corps);
        $this->assertMatchesRegularExpression('#Account created on\s*\d{2}/\d{2}/\d{4}#', $corps, 'Date du compte au format format.date.');
        $this->assertSelectorTextContains('table.cart-table tbody tr td:nth-child(2)', '/', 'Date de la commande dans la liste.');
        $this->assertMatchesRegularExpression('#€\d[\d,]*\.\d{2}#', $corps, 'Prix au format anglais.');
    }

    public function testCommandeEnAnglaisAvecStatutDateEtPrix(): void
    {
        $client = static::createClient();
        $client->loginUser($user = UserFactory::createOne());
        $commande = OrderFactory::new()->pour($user)->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 123456]), 1]])->soumise()->create();

        $page = $client->request('GET', '/en/commande/'.$commande->getId()->toRfc4122());

        $this->verifierPageAnglaise($page, 'Order '.$commande->getReference(), 'Placed on', ['Passée le', 'Statut', 'En attente de paiement', 'Prix unitaire', 'Adresse de livraison', 'Total HT', 'Payer']);
        $corps = $page->filter('body')->text();
        $this->assertStringContainsString('Awaiting payment', $corps);
        $this->assertStringContainsString('Belgium', $corps);
        $this->assertMatchesRegularExpression('#Placed on \d{2}/\d{2}/\d{4} at \d{2}:\d{2}#', $corps, 'Date au format format.datetime en.');
        $this->assertStringContainsString('€1,234.56', $corps, 'Prix au format anglais, sans float.');
        $this->assertStringContainsString('Pay €', $corps);
    }

    public function testPaiementFactifEnAnglais(): void
    {
        $client = static::createClient();
        $client->loginUser($user = UserFactory::createOne());
        $commande = OrderFactory::new()->pour($user)->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();

        $page = $client->request('GET', '/en/paiement/'.$commande->getId()->toRfc4122());

        $this->verifierPageAnglaise($page, 'Payment for order '.$commande->getReference(), 'Demo mode', ['Mode démonstration', 'Simuler', 'Montant à payer', 'Retour à la commande']);
        $corps = $page->filter('body')->text();
        foreach (['Simulate success', 'Simulate failure / insufficient funds', 'Simulate abandonment', 'Amount due (incl. VAT)', 'Back to the order'] as $libelle) {
            $this->assertStringContainsString($libelle, $corps);
        }
    }

    public function testCheckoutEnAnglais(): void
    {
        $client = static::createClient();
        $this->ajouter($client, ProductFactory::createOne(['stock' => 5]));

        $page = $client->request('GET', '/en/commander');

        $this->assertResponseIsSuccessful();
        $this->assertPageTitleContains('Checkout');
        $corps = $page->filter('body')->text();
        foreach (['Complete my order', 'Delivery address', 'Country: Belgium', 'Confirm order', 'Summary', 'Edit my cart'] as $libelle) {
            $this->assertStringContainsString($libelle, $corps);
        }
        $this->assertStringNotContainsString('Valider ma commande', $corps);
    }

    public function testEnumTriEtMentionTvaEnAnglais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10]);

        $page = $client->request('GET', '/en/catalogue');
        $options = $page->filter('#champ-tri option')->each(static fn (Crawler $o): string => trim($o->text()));
        $this->assertSame(['Name (A to Z)', 'Price: low to high', 'Price: high to low', 'Newest'], $options, 'Options de tri traduites (enum.catalogue_sort).');

        $page = $client->request('GET', '/en/catalogue/'.$produit->getId()->toRfc4122());
        $this->assertSelectorTextContains('.vat-note', 'Incl. VAT at 21%', 'Mention de TVA via enum.vat_rate.');
    }

    public function testCompteurDeResultatsAuSingulierEtAuPluriel(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Zzyzx alpha']);
        ProductFactory::createOne(['name' => 'Zzyzx beta']);
        ProductFactory::createOne(['name' => 'Autre instrument']);

        $client->request('GET', '/en/catalogue?q=alpha');
        $this->assertSelectorTextContains('.result-count', '1 product for');
        $this->assertSelectorTextNotContains('.result-count', '1 products');

        $client->request('GET', '/en/catalogue?q=Zzyzx');
        $this->assertSelectorTextContains('.result-count', '2 products for “Zzyzx”');

        $client->request('GET', '/en/catalogue');
        $this->assertSelectorTextContains('.result-count', '3 products');
    }

    public function testSousTotalEtBadgeDuPanierAuSingulierEtAuPluriel(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 2500]);
        $this->ajouter($client, $produit);

        $page = $client->request('GET', '/en/panier');
        $this->assertStringContainsString('Subtotal (1 item)', $page->filter('.cart-totals')->text());
        $this->assertSame('1 item in your cart', $page->filter('.user-nav .cart-badge')->attr('aria-label'));
        $this->assertStringContainsString('€275.00 more for free shipping', $page->filter('.cart-totals')->text(), 'Seuil de livraison offerte (30000 - 2500 centimes).');

        $this->ajouter($client, $produit);
        $page = $client->request('GET', '/en/panier');
        $this->assertStringContainsString('Subtotal (2 items)', $page->filter('.cart-totals')->text());
        $this->assertSame('2 items in your cart', $page->filter('.user-nav .cart-badge')->attr('aria-label'));
    }

    public function testLivraisonOfferteEnAnglaisAuDessusDuSeuil(): void
    {
        $client = static::createClient();
        $this->ajouter($client, ProductFactory::createOne(['stock' => 10, 'priceInCents' => 30000]));

        $page = $client->request('GET', '/en/panier');

        $this->assertMatchesRegularExpression('#Shipping \(Belgium\)\s*free#', $page->filter('.cart-totals')->text());
    }

    public function testSelecteurDeLangueAriaLabelsDansLesDeuxLangues(): void
    {
        $client = static::createClient();

        $page = $client->request('GET', '/en');
        $this->assertSame('Language', $page->filter('nav.locale-switcher')->attr('aria-label'));
        $this->assertSame('Français', $page->filter('nav.locale-switcher a[hreflang="fr"]')->attr('aria-label'));
        $this->assertSame('English', $page->filter('nav.locale-switcher a[hreflang="en"]')->attr('aria-label'));
        $this->assertSame('FR', trim($page->filter('nav.locale-switcher a[hreflang="fr"]')->text()));
        $this->assertSame('EN', trim($page->filter('nav.locale-switcher a[hreflang="en"]')->text()));

        $page = $client->request('GET', '/fr');
        $this->assertSame('Langue', $page->filter('nav.locale-switcher')->attr('aria-label'));
        $this->assertSame('Français', $page->filter('nav.locale-switcher a[hreflang="fr"]')->attr('aria-label'));
        $this->assertSame('English', $page->filter('nav.locale-switcher a[hreflang="en"]')->attr('aria-label'));
    }

    public function testComposantsLiveSeRendentAvecLesLibellesAnglais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 2500]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->setRouteLocale('en');
        $html = (string) $bouton->render();
        $this->assertStringContainsString('Add to cart', $html);
        $this->assertStringContainsString('Quantity', $html);
        $this->assertStringNotContainsString('Ajouter au panier', $html);

        $bouton->call('add');
        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->setRouteLocale('en');
        $html = (string) $panier->render();
        $this->assertStringContainsString('Subtotal (1 item)', $html);
        $this->assertStringContainsString('Decrease quantity', $html);
        $this->assertStringContainsString('Remove', $html);
        $this->assertStringNotContainsString('Retirer', $html);

        $badge = $this->createLiveComponent('CartBadgeComponent', [], $client);
        $badge->setRouteLocale('en');
        $this->assertStringContainsString('1 item in your cart', (string) $badge->render());
    }
}
