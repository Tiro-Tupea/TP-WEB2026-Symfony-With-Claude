<?php

declare(strict_types=1);

namespace App\Tests\Integration\Payment;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentException;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentProcessor;
use App\Payment\PaymentResult;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaymentProcessorTest extends KernelTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function processeur(): PaymentProcessor
    {
        return self::getContainer()->get(PaymentProcessor::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function commandeEnAttente(int $stock = 10, int $quantite = 3): Order
    {
        $produit = ProductFactory::createOne(['stock' => $stock]);

        return OrderFactory::new()->avecLignes([[$produit, $quantite]])->soumise()->create();
    }

    private function stock(Order $commande): int
    {
        $this->em()->clear();

        /** @var OrderItem $ligne */
        $ligne = $this->trouver(Order::class, $commande->getId())->getItems()->first();
        $produit = $ligne->getProduct();
        $this->assertNotNull($produit);

        return $produit->getStock();
    }

    private function statut(Order $commande): OrderStatus
    {
        $this->em()->clear();

        return $this->trouver(Order::class, $commande->getId())->getStatus();
    }

    public function testSuccesPayeLaCommandeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        $commande = $this->commandeEnAttente(10, 3);

        $this->processeur()->process($commande, PaymentResult::Success);

        $this->assertSame(OrderStatus::Paid, $this->statut($commande), 'La commande doit être payée.');
        $this->assertSame(7, $this->stock($commande), 'Le stock doit être décrémenté de la quantité commandée.');
        $this->assertEmailCount(1);
    }

    public function testDoubleSuccesLeveUneExceptionEtNeDecrementeLeStockQuUneFois(): void
    {
        $commande = $this->commandeEnAttente(10, 3);
        $this->processeur()->process($commande, PaymentResult::Success);

        try {
            $this->processeur()->process($commande, PaymentResult::Success);
            $this->fail('Le second paiement aurait dû être refusé.');
        } catch (PaymentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(7, $this->stock($commande), 'Le stock ne doit être décrémenté qu\'une fois.');
        $this->assertSame(OrderStatus::Paid, $this->statut($commande));
        $this->assertEmailCount(1, message: 'Un seul email doit être envoyé.');
    }

    public function testStockInsuffisantLeveUneExceptionSansRienChanger(): void
    {
        $commande = $this->commandeEnAttente(10, 3);
        /** @var OrderItem $ligne */
        $ligne = $commande->getItems()->first();
        $produitCommande = $ligne->getProduct();
        $this->assertNotNull($produitCommande);
        $this->trouver(Product::class, $produitCommande->getId())->setStock(2);
        $this->em()->flush();

        try {
            $this->processeur()->process($commande, PaymentResult::Success);
            $this->fail('Une PaymentException était attendue.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString('Stock insuffisant', $e->getMessage());
        }

        $this->assertSame(OrderStatus::PendingPayment, $this->statut($commande), 'La commande doit rester en attente de paiement.');
        $this->assertSame(2, $this->stock($commande), 'Le stock doit rester intact.');
        $this->assertEmailCount(0);
    }

    public function testEchecNeChangeRienEtLaCommandeResteEnAttente(): void
    {
        $commande = $this->commandeEnAttente(10, 3);

        $this->processeur()->process($commande, PaymentResult::Failure);

        $this->assertSame(OrderStatus::PendingPayment, $this->statut($commande));
        $this->assertSame(10, $this->stock($commande));
        $this->assertEmailCount(0);
    }

    public function testAbandonAnnuleLaCommandeSansToucherAuStock(): void
    {
        $commande = $this->commandeEnAttente(10, 3);

        $this->processeur()->process($commande, PaymentResult::Abandoned);

        $this->assertSame(OrderStatus::Cancelled, $this->statut($commande));
        $this->assertSame(10, $this->stock($commande));
        $this->assertEmailCount(0);
    }

    public function testProduitSupprimeEstIgnoreParLAbonneEtLePaiementAboutit(): void
    {
        $supprime = ProductFactory::createOne(['stock' => 5]);
        $conserve = ProductFactory::createOne(['stock' => 8]);
        $commande = OrderFactory::new()->avecLignes([[$supprime, 2], [$conserve, 3]])->soumise()->create();
        $idCommande = $commande->getId();
        $idConserve = $conserve->getId();

        $em = $this->em();
        $em->remove($this->trouver(Product::class, $supprime->getId()));
        $em->flush();
        $em->clear();

        $this->processeur()->process($this->trouver(Order::class, $idCommande), PaymentResult::Success);

        $em->clear();
        $this->assertSame(OrderStatus::Paid, $this->trouver(Order::class, $idCommande)->getStatus());
        $this->assertSame(5, $this->trouver(Product::class, $idConserve)->getStock(), 'Le produit restant est décrémenté.');
        $this->assertEmailCount(1);
    }

    /**
     * @return iterable<string, array{0: PaymentResult}>
     */
    public static function issues(): iterable
    {
        foreach (PaymentResult::cases() as $issue) {
            yield $issue->value => [$issue];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('issues')]
    public function testCommandeDejaPayeeEstRefuseeQuelleQueSoitLIssue(PaymentResult $issue): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 2]])->payee()->create();

        $this->expectException(PaymentException::class);
        $this->processeur()->process($commande, $issue);
    }

    public function testCommandeAnnuleeEstRefuseeAuPaiement(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 2]])->annulee()->create();

        $this->expectException(PaymentException::class);
        $this->processeur()->process($commande, PaymentResult::Success);
    }

    public function testLaPasserelleFactiveFournitLUrlDeLaPageDeSimulation(): void
    {
        $commande = $this->commandeEnAttente();

        $passerelle = self::getContainer()->get(PaymentGatewayInterface::class);

        // @phpstan-ignore method.alreadyNarrowedType (le service est déjà typé FakePaymentGateway par l'extension Symfony : on vérifie l'alias configuré)
        $this->assertInstanceOf(FakePaymentGateway::class, $passerelle);
        $this->assertSame('/fr/paiement/'.$commande->getId()->toRfc4122(), $passerelle->startPayment($commande));
    }
}
