<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PaymentException;
use App\Payment\PaymentProcessor;
use App\Payment\PaymentResult;
use App\Service\Admin\AdminOrderTransitioner;
use App\Service\Admin\AdminOrderTransitionException;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AdminOrderTransitionerTest extends KernelTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function transitionneur(): AdminOrderTransitioner
    {
        return self::getContainer()->get(AdminOrderTransitioner::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function statut(Order $commande): OrderStatus
    {
        $this->em()->clear();

        return $this->trouver(Order::class, $commande->getId())->getStatus();
    }

    private function stock(Product $produit): int
    {
        $this->em()->clear();

        return $this->trouver(Product::class, $produit->getId())->getStock();
    }

    public function testExpedierUneCommandePayeeLaPasseEnExpediee(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();

        $resultat = $this->transitionneur()->apply($commande->getId(), 'ship');

        $this->assertSame(OrderStatus::Shipped, $resultat->getStatus());
        $this->assertSame(OrderStatus::Shipped, $this->statut($commande));
    }

    public function testAnnulerUneCommandeEnAttenteNeToucheAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->soumise()->create();

        $this->transitionneur()->apply($commande->getId(), 'cancel');

        $this->assertSame(OrderStatus::Cancelled, $this->statut($commande));
        $this->assertSame(5, $this->stock($produit));
    }

    /** Décision produit : le remboursement ne remet pas le stock en vente automatiquement. */
    public function testRembourserNeModifiePasLeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create();
        $this->assertSame(3, $this->stock($produit), 'Le paiement a décrémenté le stock.');

        $this->transitionneur()->apply($commande->getId(), 'refund');

        $this->assertSame(OrderStatus::Refunded, $this->statut($commande));
        $this->assertSame(3, $this->stock($produit), 'Le remboursement ne doit pas toucher au stock.');
    }

    /** @return iterable<string, array{0: string}> */
    public static function transitionsHorsListeBlanche(): iterable
    {
        yield 'pay réservée au PaymentProcessor' => ['pay'];
        yield 'submit' => ['submit'];
        yield 'transition inconnue' => ['inventee'];
        yield 'vide' => [''];
    }

    #[DataProvider('transitionsHorsListeBlanche')]
    public function testTransitionHorsListeBlancheEstRefuseeSansRienChanger(string $transition): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();

        try {
            $this->transitionneur()->apply($commande->getId(), $transition);
            $this->fail(\sprintf('La transition « %s » aurait dû être refusée.', $transition));
        } catch (AdminOrderTransitionException $e) {
            $this->assertStringContainsString('n\'est pas autorisée', $e->getMessage());
        }

        $this->assertSame(OrderStatus::PendingPayment, $this->statut($commande));
        $this->assertSame(5, $this->stock($produit));
    }

    /** @return iterable<string, array{0: string, 1: string}> état de départ, transition impossible */
    public static function transitionsImpossibles(): iterable
    {
        yield 'expédier une commande en attente' => ['soumise', 'ship'];
        yield 'rembourser une commande en attente' => ['soumise', 'refund'];
        yield 'annuler une commande payée' => ['payee', 'cancel'];
        yield 'expédier deux fois' => ['expediee', 'ship'];
        yield 'annuler une commande expédiée' => ['expediee', 'cancel'];
        yield 'expédier une commande annulée' => ['annulee', 'ship'];
        yield 'rembourser une commande annulée' => ['annulee', 'refund'];
    }

    #[DataProvider('transitionsImpossibles')]
    public function testTransitionImpossibleDansLEtatCourantEstRefusee(string $etat, string $transition): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->$etat()->create();
        $avant = $commande->getStatus();

        try {
            $this->transitionneur()->apply($commande->getId(), $transition);
            $this->fail('La transition aurait dû être refusée.');
        } catch (AdminOrderTransitionException $e) {
            $this->assertStringContainsString('Impossible d\'appliquer', $e->getMessage());
        }

        $this->assertSame($avant, $this->statut($commande), 'Le statut doit rester inchangé.');
    }

    public function testCommandeInexistanteLeveUneException(): void
    {
        $this->expectException(AdminOrderTransitionException::class);
        $this->expectExceptionMessage('Commande introuvable');

        $this->transitionneur()->apply(Uuid::v7(), 'ship');
    }

    /**
     * Concurrence logique : l'admin annule une commande en attente, puis le paiement (qui avait chargé la
     * commande avant l'annulation) est tenté : il doit être refusé et le stock rester intact.
     */
    public function testAnnulationAdminPuisPaiementReussiEstRefuseSansToucherAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->soumise()->create();
        $this->assertSame(OrderStatus::PendingPayment, $commande->getStatus(), 'Instance du paiement chargée avant l\'annulation.');

        $this->transitionneur()->apply($commande->getId(), 'cancel');

        try {
            self::getContainer()->get(PaymentProcessor::class)->process($commande, PaymentResult::Success);
            $this->fail('Le paiement d\'une commande annulée doit être refusé.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString('n\'est pas en attente de paiement', $e->getMessage());
        }

        $this->assertSame(OrderStatus::Cancelled, $this->statut($commande));
        $this->assertSame(5, $this->stock($produit), 'Le stock ne doit pas être décrémenté.');
        $this->assertEmailCount(0);
    }
}
