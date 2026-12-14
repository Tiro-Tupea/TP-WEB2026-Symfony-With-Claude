<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Enum\CatalogueSort;
use App\Factory\BrandFactory;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositorySearchTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function repository(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    /**
     * @param iterable<\App\Entity\Product> $items
     *
     * @return list<string>
     */
    private static function noms(iterable $items): array
    {
        $noms = [];
        foreach ($items as $p) {
            $noms[] = $p->getName();
        }

        return $noms;
    }

    public function testRechercheParNomDeProduitAvecTotalCoherent(): void
    {
        ProductFactory::createOne(['name' => 'Clarinette Buffet']);
        ProductFactory::createOne(['name' => 'Clarinette Yamaha']);
        ProductFactory::createOne(['name' => 'Trompette Bach']);

        $page = $this->repository()->paginateActive(1, 12, null, 'clari');

        $this->assertSame(2, $page->total, 'Le total ne compte que les produits correspondants.');
        $this->assertCount(2, $page->items);
    }

    public function testRechercheParNomDeMarqueEtDeCategorie(): void
    {
        $marque = BrandFactory::createOne(['name' => 'Zorglub']);
        $categorie = CategoryFactory::createOne(['name' => 'Hautbois', 'slug' => 'hautbois']);
        ProductFactory::createOne(['name' => 'Instrument A', 'brand' => $marque]);
        ProductFactory::createOne(['name' => 'Instrument B', 'category' => $categorie]);
        ProductFactory::createOne(['name' => 'Instrument C']);

        $this->assertSame(['Instrument A'], self::noms($this->repository()->paginateActive(1, 12, null, 'zorglub')->items));
        $this->assertSame(['Instrument B'], self::noms($this->repository()->paginateActive(1, 12, null, 'hautbois')->items));
    }

    public function testRechercheInsensibleALaCasseEtAuxAccents(): void
    {
        ProductFactory::createOne(['name' => 'Flûte traversière']);

        $page = $this->repository()->paginateActive(1, 12, null, 'FLUTE');

        $this->assertSame(1, $page->total, 'La collation de la base doit ignorer casse et accents (« FLUTE » trouve « Flûte »).');
    }

    public function testLesJokersLikeSontNeutralises(): void
    {
        ProductFactory::createOne(['name' => 'Flute 100% bois']);
        ProductFactory::createOne(['name' => 'Flute_basse']);
        ProductFactory::createOne(['name' => 'Autre instrument']);

        $this->assertSame(['Flute 100% bois'], self::noms($this->repository()->paginateActive(1, 12, null, '%')->items), '« % » est littéral.');
        $this->assertSame(['Flute_basse'], self::noms($this->repository()->paginateActive(1, 12, null, '_')->items), '« _ » est littéral.');
    }

    public function testRechercheSansResultatEtExclusionDesInactifs(): void
    {
        ProductFactory::createOne(['name' => 'Clarinette cachée', 'isActive' => false]);

        $page = $this->repository()->paginateActive(1, 12, null, 'clarinette');

        $this->assertSame(0, $page->total);
        $this->assertSame([], self::noms($page->items));
    }

    public function testTriParPrixCroissantEtDecroissant(): void
    {
        ProductFactory::createOne(['name' => 'Moyen', 'priceInCents' => 20000]);
        ProductFactory::createOne(['name' => 'Cher', 'priceInCents' => 90000]);
        ProductFactory::createOne(['name' => 'Bon marche', 'priceInCents' => 5000]);

        $this->assertSame(['Bon marche', 'Moyen', 'Cher'], self::noms($this->repository()->paginateActive(1, 12, null, null, CatalogueSort::PriceAsc)->items));
        $this->assertSame(['Cher', 'Moyen', 'Bon marche'], self::noms($this->repository()->paginateActive(1, 12, null, null, CatalogueSort::PriceDesc)->items));
    }

    public function testTriParNomParDefaut(): void
    {
        ProductFactory::createOne(['name' => 'Bugle']);
        ProductFactory::createOne(['name' => 'Alto']);

        $this->assertSame(['Alto', 'Bugle'], self::noms($this->repository()->paginateActive(1, 12)->items));
    }

    public function testTriADegalitePaginationStableSansDoublonNiPerte(): void
    {
        ProductFactory::createMany(5, ['priceInCents' => 10000]);

        $vus = [];
        foreach ([1, 2, 3] as $numero) {
            foreach ($this->repository()->paginateActive($numero, 2, null, null, CatalogueSort::PriceAsc)->items as $p) {
                $vus[] = (string) $p->getId();
            }
        }

        $this->assertCount(5, $vus);
        $this->assertCount(5, array_unique($vus), 'Le départage par id évite doublons et pertes entre pages.');
    }

    public function testRechercheEtCategorieCombinees(): void
    {
        $cuivres = CategoryFactory::createOne(['name' => 'Cuivres', 'slug' => 'cuivres']);
        $bois = CategoryFactory::createOne(['name' => 'Bois', 'slug' => 'bois']);
        ProductFactory::createOne(['name' => 'Jupiter cuivre', 'category' => $cuivres]);
        ProductFactory::createOne(['name' => 'Jupiter bois', 'category' => $bois]);

        $page = $this->repository()->paginateActive(1, 12, $cuivres, 'jupiter');

        $this->assertSame(['Jupiter cuivre'], self::noms($page->items));
        $this->assertSame(1, $page->total);
    }
}
