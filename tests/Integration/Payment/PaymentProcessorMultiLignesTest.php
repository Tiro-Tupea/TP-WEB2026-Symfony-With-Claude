<?php

declare(strict_types=1);

namespace App\Tests\Integration\Payment;

use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PaymentException;
use App\Payment\PaymentProcessor;
use App\Payment\PaymentResult;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Cas limites du paiement avec plusieurs lignes : décrément exact, stock épuisé, atomicité.
 */
final class PaymentProcessorMultiLignesTest extends KernelTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function stockDe(Product $produit): int
    {
        $this->em()->clear();

        return $this->trouver(Product::class, $produit->getId())->getStock();
    }

    public function testChaqueProduitEstDecrementeDeSaPropreQuantite(): void
    {
        $a = ProductFactory::createOne(['stock' => 10]);
        $b = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$a, 4], [$b, 1]])->soumise()->create();

        self::getContainer()->get(PaymentProcessor::class)->process($commande, PaymentResult::Success);

        $this->assertSame(6, $this->stockDe($a));
        $this->assertSame(4, $this->stockDe($b));
    }

    public function testLeStockPeutEtreEpuiseExactement(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 3]])->soumise()->create();

        self::getContainer()->get(PaymentProcessor::class)->process($commande, PaymentResult::Success);

        $this->assertSame(0, $this->stockDe($produit), 'Le stock doit tomber à zéro, jamais en négatif.');
    }

    public function testStockInsuffisantSurUneLigneNeDecrementeAucunProduit(): void
    {
        $a = ProductFactory::createOne(['stock' => 10]);
        $b = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$a, 2], [$b, 5]])->soumise()->create();
        $this->trouver(Product::class, $b->getId())->setStock(4);
        $this->em()->flush();

        try {
            self::getContainer()->get(PaymentProcessor::class)->process($commande, PaymentResult::Success);
            $this->fail('Une PaymentException était attendue.');
        } catch (PaymentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(10, $this->stockDe($a), 'Aucun produit ne doit être décrémenté (atomicité).');
        $this->assertSame(4, $this->stockDe($b));
        $this->em()->clear();
        $this->assertSame(OrderStatus::PendingPayment, $this->trouver(\App\Entity\Order::class, $commande->getId())->getStatus());
    }

    public function testAbandonPuisPaiementEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();
        $processeur = self::getContainer()->get(PaymentProcessor::class);
        $processeur->process($commande, PaymentResult::Abandoned);

        $this->expectException(PaymentException::class);
        $processeur->process($commande, PaymentResult::Success);
    }
}
