<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Checkout;

use App\Dto\CheckoutData;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use App\Service\CartService;
use App\Service\Checkout\CartChangedException;
use App\Service\Checkout\EmptyCartException;
use App\Service\Checkout\OrderPlacer;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderPlacerTest extends KernelTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    protected function setUp(): void
    {
        self::bootKernel();
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $request->cookies->set($session->getName(), 'abc');
        self::getContainer()->get(RequestStack::class)->push($request);
    }

    private function panier(): CartService
    {
        return self::getContainer()->get(CartService::class);
    }

    private function placer(): OrderPlacer
    {
        return self::getContainer()->get(OrderPlacer::class);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function donnees(): CheckoutData
    {
        return new CheckoutData(
            email: 'invite@example.com',
            firstName: 'Jeanne',
            lastName: 'Martin',
            recipientName: 'Jeanne Martin',
            line1: 'Rue de la Loi 16',
            postalCode: '1000',
            city: 'Bruxelles',
            phone: '+32 2 123 45 67',
        );
    }

    private function compterCommandes(): int
    {
        $this->em()->clear();

        return self::getContainer()->get(OrderRepository::class)->count([]);
    }

    public function testCommandeInviteEstCreeeEnAttenteDePaiementEtLePanierEstVide(): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 10]);
        $this->panier()->add($produit, 3);

        $commande = $this->placer()->place($this->donnees(), null);

        $this->assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        $this->assertTrue($commande->isGuest());
        $this->assertSame('invite@example.com', $commande->getCustomerEmail());
        $this->assertMatchesRegularExpression('/^CMD-\d{8}-[A-Z0-9]{6}$/', $commande->getReference());
        $this->assertTrue($this->panier()->isEmpty(), 'Le panier doit être vidé après la commande.');
        $this->assertSame('BE', $commande->getShippingAddress()->getCountryCode());
    }

    public function testCommandeEstPersistee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->panier()->add($produit, 1);

        $commande = $this->placer()->place($this->donnees(), null);
        $id = $commande->getId();
        $this->em()->clear();

        $rechargee = $this->em()->find(Order::class, $id);
        $this->assertNotNull($rechargee, 'La commande doit être en base.');
        $this->assertSame(OrderStatus::PendingPayment, $rechargee->getStatus());
        $this->assertCount(1, $rechargee->getItems());
    }

    public function testCommandeClientConnecteLieLeClientEtCopieSesCoordonnees(): void
    {
        $client = UserFactory::createOne(['email' => 'client@example.com', 'firstName' => 'Paul', 'lastName' => 'Durand']);
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->panier()->add($produit, 1);

        $commande = $this->placer()->place($this->donnees(), $client);

        $this->assertFalse($commande->isGuest());
        $this->assertSame($client->getId()->toRfc4122(), $commande->getCustomer()?->getId()->toRfc4122());
        $this->assertSame('client@example.com', $commande->getCustomerEmail(), 'L\'email vient du compte, pas du formulaire.');
        $this->assertSame('Paul', $commande->getCustomerFirstName());
        $this->assertSame('Durand', $commande->getCustomerLastName());
    }

    public function testSnapshotDesLignesResisteAuChangementDuProduit(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Saxophone alto', 'priceInCents' => 99900, 'stock' => 10]);
        $this->panier()->add($produit, 2);
        $commande = $this->placer()->place($this->donnees(), null);
        $id = $commande->getId();

        $produit->setPriceInCents(1)->setName('Renommé')->setStock(0);
        $this->em()->flush();
        $this->em()->clear();

        /** @var OrderItem $ligne */
        $ligne = $this->trouver(Order::class, $id)->getItems()->first();
        $this->assertSame('Saxophone alto', $ligne->getProductName());
        $this->assertSame(99900, $ligne->getUnitPriceInCents(), 'Le prix figé ne doit pas suivre le produit.');
        $this->assertSame(2, $ligne->getQuantity());
    }

    public function testTotauxEtPortSontCalculesEnCentimes(): void
    {
        $a = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 10]);
        $b = ProductFactory::createOne(['priceInCents' => 4505, 'stock' => 10]);
        $this->panier()->add($a, 3);
        $this->panier()->add($b, 2);

        $commande = $this->placer()->place($this->donnees(), null);

        $this->assertSame(15007, $commande->getSubtotalInCents());
        $this->assertSame(990, $commande->getShippingInCents());
        $this->assertSame(2100, $commande->getShippingVatRateBasisPoints());
        $this->assertSame(15997, $commande->getTotalInCents());
        $this->assertSame($commande->getTotalInCents(), $commande->getTotalExclTaxInCents() + $commande->getTotalTaxInCents(), 'HT + TVA = TTC, sans écart d\'arrondi.');
    }

    public function testPortOffertAuSeuil(): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => 30000, 'stock' => 10]);
        $this->panier()->add($produit, 1);

        $commande = $this->placer()->place($this->donnees(), null);

        $this->assertSame(0, $commande->getShippingInCents());
        $this->assertSame(30000, $commande->getTotalInCents());
    }

    public function testLeStockNEstPasDecremente(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->panier()->add($produit, 4);

        $this->placer()->place($this->donnees(), null);
        $this->em()->clear();

        $this->assertSame(10, $this->trouver(Product::class, $produit->getId())->getStock(), 'Seul le paiement consomme le stock.');
    }

    public function testPanierVideLeveEmptyCartException(): void
    {
        $this->expectException(EmptyCartException::class);

        $this->placer()->place($this->donnees(), null);
    }

    public function testStockInsuffisantLeveCartChangedExceptionSansCommandeEtPanierIntact(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5, 'name' => 'Trombone']);
        $this->panier()->add($produit, 4);
        $produit->setStock(2);
        $this->em()->flush();

        try {
            $this->placer()->place($this->donnees(), null);
            $this->fail('Un stock insuffisant doit empêcher la commande.');
        } catch (CartChangedException $e) {
            $this->assertStringContainsString('Trombone', $e->getMessage());
            $this->assertCount(1, $e->getMessages());
        }

        $this->assertSame(0, $this->compterCommandes(), 'Aucune commande ne doit être créée.');
        $this->assertSame([$produit->getId()->toRfc4122() => 4], $this->panier()->getQuantities(), 'Le panier doit rester intact.');
    }

    public function testProduitDesactiveLeveCartChangedException(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->panier()->add($produit, 1);
        $produit->setIsActive(false);
        $this->em()->flush();

        $this->expectException(CartChangedException::class);
        try {
            $this->placer()->place($this->donnees(), null);
        } finally {
            $this->assertSame(0, $this->compterCommandes());
            $this->assertFalse($this->panier()->isEmpty());
        }
    }

    public function testToutesLesAnomaliesSontRapporteesEnUneFois(): void
    {
        $a = ProductFactory::createOne(['stock' => 5, 'name' => 'A']);
        $b = ProductFactory::createOne(['stock' => 5, 'name' => 'B']);
        $this->panier()->add($a, 3);
        $this->panier()->add($b, 3);
        $a->setStock(1);
        $b->setIsActive(false);
        $this->em()->flush();

        try {
            $this->placer()->place($this->donnees(), null);
            $this->fail('Exception attendue.');
        } catch (CartChangedException $e) {
            $this->assertCount(2, $e->getMessages());
        }
    }

    public function testEchecDeLaTransitionAnnuleLaTransaction(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->panier()->add($produit, 1);
        // Email de l'invité invalide : la garde « Default » de la transition submit refuse la commande.
        $donnees = new CheckoutData(email: 'pas-un-email', firstName: 'Jeanne', lastName: 'Martin', recipientName: 'Jeanne Martin', line1: 'Rue 1', postalCode: '1000', city: 'Bruxelles');

        try {
            $this->placer()->place($donnees, null);
            $this->fail('La garde du workflow doit refuser une commande invalide.');
        } catch (\Symfony\Component\Workflow\Exception\NotEnabledTransitionException) {
        }

        $this->assertSame(0, $this->compterCommandes(), 'La transaction doit être annulée.');
        $this->assertFalse($this->panier()->isEmpty(), 'Le panier n\'est vidé qu\'après validation en base.');
    }
}
