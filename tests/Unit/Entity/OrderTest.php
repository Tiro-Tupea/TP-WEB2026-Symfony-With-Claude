<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\VatRate;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class OrderTest extends TestCase
{
    private function adresse(): Address
    {
        return new Address('Jean Dupont', 'Rue 1', null, '1000', 'Bruxelles');
    }

    private function commande(): Order
    {
        return new Order('CMD-20261211-ABCDEF', 'jean@example.com', 'Jean', 'Dupont', $this->adresse());
    }

    private function produit(int $prix, VatRate $taux = VatRate::Standard): Product
    {
        return (new Product())->setName('Produit '.$prix.$taux->value)->setPriceInCents($prix)->setVatRate($taux)->setStock(50);
    }

    public function testUneNouvelleCommandeEstUnPanierVideAvecUnUuidV7(): void
    {
        $commande = $this->commande();

        $this->assertInstanceOf(UuidV7::class, $commande->getId());
        $this->assertSame(OrderStatus::Cart, $commande->getStatus());
        $this->assertCount(0, $commande->getItems());
        $this->assertSame(0, $commande->getTotalInCents());
        $this->assertSame(0, $commande->getTotalTaxInCents());
        $this->assertSame(0, $commande->getTotalExclTaxInCents());
        $this->assertTrue($commande->isGuest());
    }

    public function testForCustomerRecopieLesCoordonneesDuClient(): void
    {
        $client = (new User('Client@Example.com'))->setFirstName('Marie')->setLastName('Curie');

        $commande = Order::forCustomer('CMD-20261211-ABCDEF', $client, $this->adresse());

        $this->assertFalse($commande->isGuest());
        $this->assertSame($client, $commande->getCustomer());
        $this->assertSame('client@example.com', $commande->getCustomerEmail());
        $this->assertSame('Marie', $commande->getCustomerFirstName());
        $this->assertSame('Curie', $commande->getCustomerLastName());
    }

    public function testLesCoordonneesCopieesNeSuiventPasLeClient(): void
    {
        $client = (new User('a@example.com'))->setFirstName('Marie')->setLastName('Curie');
        $commande = Order::forCustomer('CMD-20261211-ABCDEF', $client, $this->adresse());

        $client->setFirstName('Autre')->setEmail('b@example.com');

        $this->assertSame('Marie', $commande->getCustomerFirstName());
        $this->assertSame('a@example.com', $commande->getCustomerEmail());
    }

    public function testLesTotauxSontCalculesEnCentimesEntiers(): void
    {
        $commande = $this->commande();
        $commande->addItem($this->produit(1999, VatRate::Standard), 2); // 3998, TVA 694
        $commande->addItem($this->produit(1999, VatRate::Reduced), 1);  // 1999, TVA 113
        $commande->addItem($this->produit(500, VatRate::Zero), 3);      // 1500, TVA 0

        $this->assertSame(7497, $commande->getSubtotalInCents());
        $this->assertSame(7497, $commande->getTotalInCents());
        $this->assertSame(807, $commande->getTotalTaxInCents());
        $this->assertSame(6690, $commande->getTotalExclTaxInCents());
    }

    public function testApplyShippingAjouteLePortEtSaTvaAuxTotaux(): void
    {
        $commande = $this->commande();
        $commande->addItem($this->produit(1999), 1);

        $commande->applyShipping(990, 2100);

        $this->assertSame(1999, $commande->getSubtotalInCents(), 'Le sous-total exclut le port.');
        $this->assertSame(990, $commande->getShippingInCents());
        $this->assertSame(2100, $commande->getShippingVatRateBasisPoints());
        $this->assertSame(172, $commande->getShippingTaxInCents());
        $this->assertSame(2989, $commande->getTotalInCents());
        $this->assertSame(347 + 172, $commande->getTotalTaxInCents());
        $this->assertSame(2989 - 519, $commande->getTotalExclTaxInCents());
    }

    public function testLePortRestePrisEnCompteApresUnAjoutDeLigne(): void
    {
        $commande = $this->commande();
        $commande->applyShipping(990, 2100);
        $commande->addItem($this->produit(1000), 1);

        $this->assertSame(1990, $commande->getTotalInCents());
    }

    public function testRemplacerLePortRecalculeLesTotaux(): void
    {
        $commande = $this->commande();
        $commande->addItem($this->produit(1000), 1);
        $commande->applyShipping(990, 2100);
        $commande->applyShipping(0, 2100);

        $this->assertSame(1000, $commande->getTotalInCents());
        $this->assertSame(0, $commande->getShippingTaxInCents());
    }

    public function testApplyShippingRefuseUnPortNegatif(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->commande()->applyShipping(-1, 2100);
    }

    public function testApplyShippingRefuseUnTauxHorsBornes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->commande()->applyShipping(100, 10_001);
    }

    public function testUnProduitNePeutEtreAjouteDeuxFois(): void
    {
        $commande = $this->commande();
        $produit = $this->produit(1000);
        $commande->addItem($produit, 1);

        $this->expectException(\LogicException::class);
        $commande->addItem($produit, 1);
    }

    public function testAddItemEstRefuseHorsEtatCart(): void
    {
        $commande = $this->commande();
        $commande->setMarking(OrderStatus::PendingPayment);

        $this->expectException(\LogicException::class);
        $commande->addItem($this->produit(1000), 1);
    }

    public function testApplyShippingEstRefuseHorsEtatCart(): void
    {
        $commande = $this->commande();
        $commande->setMarking(OrderStatus::Paid);

        $this->expectException(\LogicException::class);
        $commande->applyShipping(990, 2100);
    }

    public function testAucunSetStatusNEstExpose(): void
    {
        $this->assertFalse(method_exists(Order::class, 'setStatus'), 'Le statut ne s\'écrit que par le workflow.');
    }

    public function testLeMarkingEstLuEtEcritParLeMarkingStore(): void
    {
        $commande = $this->commande();

        $commande->setMarking(OrderStatus::Paid);

        $this->assertSame(OrderStatus::Paid, $commande->getMarking());
        $this->assertSame(OrderStatus::Paid, $commande->getStatus());
    }

    public function testLesTotauxNeFlottentJamais(): void
    {
        $commande = $this->commande();
        $commande->addItem($this->produit(3333, VatRate::Intermediate), 7);
        $commande->applyShipping(990, 2100);

        foreach ([$commande->getSubtotalInCents(), $commande->getTotalInCents(), $commande->getTotalTaxInCents(), $commande->getTotalExclTaxInCents(), $commande->getShippingTaxInCents()] as $montant) {
            // @phpstan-ignore method.alreadyNarrowedType (garde-fou de non-régression : les montants restent des entiers)
            $this->assertIsInt($montant);
        }
    }
}
