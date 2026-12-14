<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testAccueilRepondEn200(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr');

        $this->assertResponseIsSuccessful('L\'accueil doit répondre 200.');
    }

    public function testCatalogueNAfficheQueLesProduitsActifs(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['name' => 'Cuivres', 'slug' => 'cuivres']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Trompette Active', 'isActive' => true]);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'Trompette Cachee', 'isActive' => false]);

        $client->request('GET', '/fr/catalogue');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.product-grid', 'Trompette Active');
        $this->assertSelectorTextNotContains('.product-grid', 'Trompette Cachee', 'Un produit inactif ne doit pas apparaître.');
    }

    public function testPaginationDeuxiemePageContientUnProduit(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['slug' => 'bois']);
        ProductFactory::createMany(13, ['category' => $categorie]);

        $crawler = $client->request('GET', '/fr/catalogue?page=2');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.product-card'), 'La page 2 de 13 produits (12 par page) contient 1 produit.');

        $crawler = $client->request('GET', '/fr/catalogue');
        $this->assertCount(12, $crawler->filter('.product-card'), 'La page 1 contient 12 produits.');
    }

    public function testFiltreParCategorieNeMontreQueCetteCategorie(): void
    {
        $client = static::createClient();
        $cuivres = CategoryFactory::createOne(['name' => 'Cuivres', 'slug' => 'cuivres']);
        $bois = CategoryFactory::createOne(['name' => 'Bois', 'slug' => 'bois']);
        ProductFactory::createOne(['category' => $cuivres, 'name' => 'Trombone Test']);
        ProductFactory::createOne(['category' => $bois, 'name' => 'Clarinette Test']);

        $client->request('GET', '/fr/catalogue?categorie=cuivres');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.product-grid', 'Trombone Test');
        $this->assertSelectorTextNotContains('.product-grid', 'Clarinette Test', 'Seule la catégorie filtrée doit s\'afficher.');
    }

    public function testSlugDeCategorieInconnuRepondEn404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/catalogue?categorie=inexistante');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testPageZeroRepondEn404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/catalogue?page=0');

        $this->assertResponseStatusCodeSame(404, 'page=0 est invalide.');
    }

    public function testDetailProduitActifAffichePrixFormate(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Saxophone Alto', 'priceInCents' => 123456, 'isActive' => true]);

        $client->request('GET', '/fr/catalogue/'.$produit->getId()->toRfc4122());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Saxophone Alto');
        $this->assertSelectorTextContains('.product-price-large', "1\u{202F}234,56\u{00A0}€");
    }

    public function testDetailProduitInactifRepondEn404(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['isActive' => false]);

        $client->request('GET', '/fr/catalogue/'.$produit->getId()->toRfc4122());

        $this->assertResponseStatusCodeSame(404);
    }

    public function testDetailUuidInexistantRepondEn404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/catalogue/0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testDetailIdentifiantNonUuidRepondEn404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/catalogue/pas-un-uuid');

        $this->assertResponseStatusCodeSame(404);
    }
}
