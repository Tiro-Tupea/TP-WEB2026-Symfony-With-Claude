<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testReferenceExists(): void
    {
        $produit = ProductFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();
        $depot = self::getContainer()->get(OrderRepository::class);

        $this->assertTrue($depot->referenceExists($commande->getReference()));
        $this->assertFalse($depot->referenceExists('CMD-20000101-AAAAAA'));
    }

    public function testFindForCustomerNeRetourneQueLesCommandesDuClient(): void
    {
        $produit = ProductFactory::createOne();
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        OrderFactory::new()->pour($moi)->avecLignes([[$produit, 1]])->soumise()->many(2)->create();
        OrderFactory::new()->pour($autre)->avecLignes([[$produit, 1]])->soumise()->create();
        OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();
        $depot = self::getContainer()->get(OrderRepository::class);

        $commandes = $depot->findForCustomer($moi);

        $this->assertCount(2, $commandes);
        foreach ($commandes as $commande) {
            $this->assertSame($moi->getId()->toRfc4122(), $commande->getCustomer()?->getId()->toRfc4122());
        }
    }

    public function testFindForCustomerRespecteLaLimite(): void
    {
        $produit = ProductFactory::createOne();
        $moi = UserFactory::createOne();
        OrderFactory::new()->pour($moi)->avecLignes([[$produit, 1]])->soumise()->many(3)->create();

        $this->assertCount(2, self::getContainer()->get(OrderRepository::class)->findForCustomer($moi, 2));
    }
}
