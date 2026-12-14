<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\BrandFactory;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueRechercheTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testRechercheTrouveLaClarinetteEtPasLaTrompette(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Clarinette Buffet']);
        ProductFactory::createOne(['name' => 'Trompette Bach']);

        $client->request('GET', '/fr/catalogue?q=clari');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.product-grid', 'Clarinette Buffet');
        $this->assertSelectorTextNotContains('.product-grid', 'Trompette Bach');
    }

    public function testRechercheIgnoreAccentsEtCasse(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Flûte traversière Pearl']);

        $client->request('GET', '/fr/catalogue?q=flute');

        $this->assertSelectorTextContains('.product-grid', 'Flûte traversière Pearl', 'La collation de la base de test doit être insensible aux accents.');
    }

    public function testRechercheSurLeNomDeMarque(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Modèle un', 'brand' => BrandFactory::createOne(['name' => 'Zorglub'])]);
        ProductFactory::createOne(['name' => 'Modèle deux']);

        $client->request('GET', '/fr/catalogue?q=zorglub');

        $this->assertSelectorTextContains('.product-grid', 'Modèle un');
        $this->assertSelectorTextNotContains('.product-grid', 'Modèle deux');
    }

    public function testLesJokersNeRenvoientPasToutLeCatalogue(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Alpha']);
        ProductFactory::createOne(['name' => 'Beta']);

        foreach (['%25', '_'] as $q) {
            $crawler = $client->request('GET', '/fr/catalogue?q='.$q);
            $this->assertResponseIsSuccessful();
            $this->assertCount(0, $crawler->filter('.product-card'), \sprintf('« %s » est littéral et ne correspond à rien.', $q));
        }
    }

    public function testTermeDeCentUnCaracteresRepond404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/catalogue?q='.str_repeat('a', 101));
        $this->assertResponseStatusCodeSame(404);

        $client->request('GET', '/fr/catalogue?q='.str_repeat('a', 100));
        $this->assertResponseIsSuccessful('100 caractères restent acceptés.');
    }

    public function testTriParPrixDansLOrdreAttendu(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Moyen', 'priceInCents' => 20000]);
        ProductFactory::createOne(['name' => 'Cher', 'priceInCents' => 90000]);
        ProductFactory::createOne(['name' => 'Bon marche', 'priceInCents' => 5000]);

        $crawler = $client->request('GET', '/fr/catalogue?tri=prix-croissant');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Bon marche', $crawler->filter('.product-card')->first()->text());
        $this->assertStringContainsString('Cher', $crawler->filter('.product-card')->last()->text());

        $crawler = $client->request('GET', '/fr/catalogue?tri=prix-decroissant');
        $this->assertStringContainsString('Cher', $crawler->filter('.product-card')->first()->text());
        $this->assertStringContainsString('Bon marche', $crawler->filter('.product-card')->last()->text());
    }

    public function testTriInconnuRepond404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/catalogue?tri=inconnu');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testCategorieEtRechercheCombinees(): void
    {
        $client = static::createClient();
        $cuivres = CategoryFactory::createOne(['name' => 'Cuivres', 'slug' => 'cuivres']);
        $bois = CategoryFactory::createOne(['name' => 'Bois', 'slug' => 'bois']);
        ProductFactory::createOne(['name' => 'Jupiter cuivre', 'category' => $cuivres]);
        ProductFactory::createOne(['name' => 'Jupiter bois', 'category' => $bois]);

        $client->request('GET', '/fr/catalogue?categorie=cuivres&q=jupiter');

        $this->assertSelectorTextContains('.product-grid', 'Jupiter cuivre');
        $this->assertSelectorTextNotContains('.product-grid', 'Jupiter bois');
    }

    public function testPageSuivanteConserveRechercheEtTri(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(13, ['name' => 'Cornet test']);
        // noms uniques non requis : la recherche porte sur le motif.

        $crawler = $client->request('GET', '/fr/catalogue?q=cornet&tri=prix-croissant');
        $href = (string) $crawler->filter('a[rel="next"]')->attr('href');

        $this->assertStringContainsString('q=cornet', $href);
        $this->assertStringContainsString('tri=prix-croissant', $href);
        $this->assertStringContainsString('page=2', $href);
    }

    public function testPageSuivanteOmetTriQuandIlVautNom(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(13, ['name' => 'Cornet test']);

        $crawler = $client->request('GET', '/fr/catalogue?q=cornet&tri=nom');
        $href = (string) $crawler->filter('a[rel="next"]')->attr('href');

        $this->assertStringContainsString('q=cornet', $href);
        $this->assertStringNotContainsString('tri=', $href, 'Le tri par défaut n\'est pas répété dans l\'URL.');
    }

    public function testPuceActivePorteAriaCurrent(): void
    {
        $client = static::createClient();
        CategoryFactory::createOne(['name' => 'Cuivres', 'slug' => 'cuivres']);
        CategoryFactory::createOne(['name' => 'Bois', 'slug' => 'bois']);

        $crawler = $client->request('GET', '/fr/catalogue?categorie=cuivres');
        $actives = $crawler->filter('.chips a[aria-current="page"]');
        $this->assertCount(1, $actives);
        $this->assertSame('Cuivres', trim($actives->text()));

        $crawler = $client->request('GET', '/fr/catalogue');
        $actives = $crawler->filter('.chips a[aria-current="page"]');
        $this->assertCount(1, $actives);
        $this->assertSame('Tout le catalogue', trim($actives->text()));
    }

    public function testMessageVideQuandAucunResultat(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Trompette']);

        $crawler = $client->request('GET', '/fr/catalogue?q=zzzintrouvable');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Aucun produit à afficher.');
        $this->assertCount(0, $crawler->filter('.product-card'));
    }

    public function testFormulaireDeRechercheReprendLaSaisieEtLeTri(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/fr/catalogue?q=sax&tri=prix-decroissant');

        $this->assertSame('sax', $crawler->filter('form#recherche input[name="q"]')->attr('value'));
        $this->assertSame('prix-decroissant', $crawler->filter('form#recherche select[name="tri"] option[selected]')->attr('value'));
    }
}
