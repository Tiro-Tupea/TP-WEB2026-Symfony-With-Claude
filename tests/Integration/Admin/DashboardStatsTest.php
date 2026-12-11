<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\Admin\DashboardStats;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class DashboardStatsTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;

    private function stats(): DashboardStats
    {
        return self::getContainer()->get(DashboardStats::class);
    }

    public function testComptageDesCommandesParStatut(): void
    {
        $produit = ProductFactory::createOne(['stock' => 50]);
        OrderFactory::new()->avecLignes([[$produit, 1]])->payee()->many(2)->create();
        OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->many(3)->create();
        OrderFactory::new()->avecLignes([[$produit, 1]])->annulee()->create();
        OrderFactory::new()->avecLignes([[$produit, 1]])->expediee()->create();

        $this->assertSame(2, $this->stats()->countOrders(OrderStatus::Paid));
        $this->assertSame(3, $this->stats()->countOrders(OrderStatus::PendingPayment));
        $this->assertSame(1, $this->stats()->countOrders(OrderStatus::Shipped));
    }

    public function testStockBasInclutLeSeuilExactEtExclutLesInactifsEtLesStocksSuffisants(): void
    {
        $this->assertSame(3, $this->stats()->getLowStockThreshold());
        $vide = ProductFactory::createOne(['name' => 'Vide', 'stock' => 0]);
        $seuil = ProductFactory::createOne(['name' => 'Au seuil', 'stock' => 3]);
        ProductFactory::createOne(['name' => 'Juste au-dessus', 'stock' => 4]);
        ProductFactory::createOne(['name' => 'Inactif bas', 'stock' => 1, 'isActive' => false]);

        $bas = $this->stats()->lowStockProducts();

        $this->assertSame([$vide->getId()->toRfc4122(), $seuil->getId()->toRfc4122()], array_map(static fn ($p): string => $p->getId()->toRfc4122(), $bas), 'Actifs seulement, stock <= 3, les plus bas d\'abord.');
    }

    public function testDernieresCommandesExcluentLesPaniers(): void
    {
        $produit = ProductFactory::createOne(['stock' => 50]);
        OrderFactory::new()->avecLignes([[$produit, 1]])->create(); // panier (cart)
        $soumise = OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();

        $dernieres = $this->stats()->latestOrders();

        $this->assertCount(1, $dernieres);
        $this->assertTrue($soumise->getId()->equals($dernieres[0]->getId()));
    }
}
