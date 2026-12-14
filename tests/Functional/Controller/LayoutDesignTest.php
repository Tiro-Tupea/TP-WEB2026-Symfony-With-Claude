<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class LayoutDesignTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testAccueilAffichageDuHerosDuFaviconEtDuLienDEvitement(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/fr');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('img[src*="hero"]'), 'Le héros est affiché.');
        $this->assertCount(1, $crawler->filter('link[rel="icon"][href*="favicon"]'), 'Le favicon est un fichier AssetMapper.');
        $this->assertCount(1, $crawler->filter('a[href="#contenu"].skip-link'), 'Lien d\'évitement présent.');
        $this->assertCount(1, $crawler->filter('main#contenu'), 'La cible du lien d\'évitement existe.');
    }

    public function testEnTeteSansFormulaireDeRechercheNiAutreFormulaire(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/fr/catalogue');

        $this->assertCount(0, $crawler->filter('header form'), 'Anonyme : aucun formulaire dans l\'en-tête.');
        $this->assertCount(1, $crawler->filter('header a.search-link[href$="/fr/catalogue#recherche"]'), 'La loupe est un lien vers le formulaire du catalogue.');
    }

    public function testEnTeteConnecteNeContientQueLeFormulaireDeDeconnexion(): void
    {
        $client = static::createClient();
        $utilisateur = \App\Factory\UserFactory::createOne();
        $client->loginUser($utilisateur);

        $crawler = $client->request('GET', '/fr');

        $this->assertCount(1, $crawler->filter('header form'));
        $this->assertCount(1, $crawler->filter('header form.logout-form'), 'Seul le formulaire de déconnexion est admis dans l\'en-tête.');
    }

    public function testImageDeCarteUtiliseLeFiltreProductCard(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'imageFilename' => 'demo/clarinettes.webp']);

        $crawler = $client->request('GET', '/fr/catalogue');

        $this->assertCount(1, $crawler->filter('.product-card img[src*="/media/cache/"][src*="product_card"][src*="demo/clarinettes.webp"]'));
    }

    public function testLiipGenereLaVignetteWebpDesCartes(): void
    {
        $client = static::createClient();

        $client->request('GET', '/media/cache/resolve/product_card/demo/clarinettes.webp');

        $statut = $client->getResponse()->getStatusCode();
        $this->assertContains($statut, [200, 301, 302], 'Liip répond par une redirection vers le cache ou par l\'image (reçu '.$statut.').');
    }
}
