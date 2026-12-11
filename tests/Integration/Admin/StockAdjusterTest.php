<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Service\Admin\StockAdjuster;
use App\Service\Admin\StockAdjustmentException;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class StockAdjusterTest extends KernelTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function ajusteur(): StockAdjuster
    {
        return self::getContainer()->get(StockAdjuster::class);
    }

    private function stockEnBase(Product $produit): int
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $this->trouver(Product::class, $produit->getId())->getStock();
    }

    public function testEntreeDeMarchandiseAugmenteLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $resultat = $this->ajusteur()->adjust($produit->getId(), 5);

        $this->assertSame(15, $resultat->getStock());
        $this->assertSame(15, $this->stockEnBase($produit), 'Le stock doit être persisté.');
    }

    public function testSortieDeMarchandiseDiminueLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $this->ajusteur()->adjust($produit->getId(), -3);

        $this->assertSame(7, $this->stockEnBase($produit));
    }

    public function testRetraitExactDuStockLeRamenerAZero(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);

        $this->ajusteur()->adjust($produit->getId(), -4);

        $this->assertSame(0, $this->stockEnBase($produit));
    }

    public function testRetraitSuperieurAuStockLeveUneExceptionEtLaisseLeStockInchange(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);

        try {
            $this->ajusteur()->adjust($produit->getId(), -3);
            $this->fail('Un stock négatif doit être refusé.');
        } catch (StockAdjustmentException $e) {
            $this->assertStringContainsString('Stock insuffisant', $e->getMessage());
        }

        $this->assertSame(2, $this->stockEnBase($produit), 'Le stock doit rester inchangé.');
    }

    public function testVariationNulleLeveUneException(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);

        $this->expectException(StockAdjustmentException::class);
        $this->ajusteur()->adjust($produit->getId(), 0);
    }

    public function testProduitInexistantLeveUneException(): void
    {
        $this->expectException(StockAdjustmentException::class);
        $this->expectExceptionMessage('Produit introuvable');
        $this->ajusteur()->adjust(Uuid::v7(), 1);
    }
}
