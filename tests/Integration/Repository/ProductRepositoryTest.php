<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;

    public function testPaginateActiveExclutLesInactifsEtCompteJuste(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(5, ['category' => $categorie, 'isActive' => true]);
        ProductFactory::createMany(3, ['category' => $categorie, 'isActive' => false]);

        $repository = self::getContainer()->get(ProductRepository::class);
        $page = $repository->paginateActive(1, 12);

        $this->assertSame(5, $page->total, 'Le total ne compte que les produits actifs.');
        $this->assertCount(5, $page->items);
        foreach ($page->items as $produit) {
            $this->assertTrue($produit->isActive(), 'Aucun produit inactif ne doit être retourné.');
        }
    }

    public function testPaginateActiveFiltreParCategorieEtPagine(): void
    {
        $cible = CategoryFactory::createOne();
        $autre = CategoryFactory::createOne();
        ProductFactory::createMany(3, ['category' => $cible]);
        ProductFactory::createMany(2, ['category' => $autre]);

        $repository = self::getContainer()->get(ProductRepository::class);
        $page = $repository->paginateActive(2, 2, $cible);

        $this->assertSame(3, $page->total);
        $this->assertCount(1, $page->items, 'La page 2 (2 par page) de 3 produits en contient 1.');
        $this->assertSame(2, $page->pageCount());
    }

    public function testFindLatestActiveIgnoreLesInactifsEtRespecteLaLimite(): void
    {
        ProductFactory::createMany(4, ['isActive' => true]);
        ProductFactory::createMany(2, ['isActive' => false]);

        $produits = self::getContainer()->get(ProductRepository::class)->findLatestActive(3);

        $this->assertCount(3, $produits);
    }

    public function testFindActiveByIdsIndexeParUuidEtExclutLesInactifs(): void
    {
        $actif = ProductFactory::createOne(['isActive' => true]);
        $autreActif = ProductFactory::createOne(['isActive' => true]);
        $inactif = ProductFactory::createOne(['isActive' => false]);
        ProductFactory::createOne();
        $repository = self::getContainer()->get(ProductRepository::class);

        $trouves = $repository->findActiveByIds([$actif->getId(), $inactif->getId(), $autreActif->getId(), \Symfony\Component\Uid\Uuid::v7()]);

        $this->assertCount(2, $trouves, 'Seuls les produits actifs et existants sont retournés.');
        $this->assertEqualsCanonicalizing([$actif->getId()->toRfc4122(), $autreActif->getId()->toRfc4122()], array_keys($trouves));
        $this->assertArrayNotHasKey($inactif->getId()->toRfc4122(), $trouves);
        $this->assertSame($actif->getId()->toRfc4122(), $trouves[$actif->getId()->toRfc4122()]->getId()->toRfc4122());
    }

    public function testFindActiveByIdsAvecListeVideRetourneUnTableauVide(): void
    {
        $this->assertSame([], self::getContainer()->get(ProductRepository::class)->findActiveByIds([]));
    }
}
