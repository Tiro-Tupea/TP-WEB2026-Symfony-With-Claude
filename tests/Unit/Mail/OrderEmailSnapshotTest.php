<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mail;

use App\Entity\Brand;
use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\VatRate;
use App\Mail\OrderEmailItem;
use App\Mail\OrderEmailSnapshot;
use App\Tests\Support\ParcoursObjets;
use PHPUnit\Framework\TestCase;

final class OrderEmailSnapshotTest extends TestCase
{
    private function commande(): Order
    {
        $commande = new Order('CMD-20261214-ABCDEF', 'jean@example.com', 'Jean', 'Dupont', new Address('Jean Dupont', 'Rue de la Loi 16', 'Bte 3', '1000', 'Bruxelles'));
        $hautbois = (new Product())->setName('Hautbois')->setBrand((new Brand())->setName('Yamaha')->setSlug('yamaha'))->setPriceInCents(1999)->setVatRate(VatRate::Standard)->setStock(10);
        $anche = (new Product())->setName('Anche')->setPriceInCents(550)->setVatRate(VatRate::Reduced)->setStock(10);
        $commande->addItem($hautbois, 2);
        $commande->addItem($anche, 3);
        $commande->applyShipping(990, 2100);

        return $commande;
    }

    public function testLInstantaneReprendLesValeursDeLaCommande(): void
    {
        $commande = $this->commande();

        $instantane = OrderEmailSnapshot::fromOrder($commande);

        $this->assertSame('CMD-20261214-ABCDEF', $instantane->reference);
        $this->assertSame('Jean', $instantane->customerFirstName);
        $this->assertSame($commande->getSubtotalInCents(), $instantane->subtotalInCents);
        $this->assertSame(990, $instantane->shippingInCents);
        $this->assertSame($commande->getTotalTaxInCents(), $instantane->totalTaxInCents);
        $this->assertSame($commande->getTotalInCents(), $instantane->totalInCents);
        $this->assertSame(2 * 1999 + 3 * 550, $instantane->subtotalInCents, 'Sous-total en centimes entiers.');
        $this->assertSame('Jean Dupont', $instantane->shippingAddress->recipientName);
        $this->assertSame('Bte 3', $instantane->shippingAddress->line2);
        $this->assertSame('1000', $instantane->shippingAddress->postalCode);
        $this->assertSame('Bruxelles', $instantane->shippingAddress->city);
    }

    public function testLesArticlesSontDesLignesScalairesEnCentimesEntiers(): void
    {
        $instantane = OrderEmailSnapshot::fromOrder($this->commande());

        $this->assertCount(2, $instantane->items);
        $this->assertContainsOnlyInstancesOf(OrderEmailItem::class, $instantane->items);
        $premier = $instantane->items[0];
        $this->assertSame('Hautbois', $premier->productName);
        $this->assertSame('Yamaha', $premier->productBrand);
        $this->assertSame(2, $premier->quantity);
        $this->assertSame(1999, $premier->unitPriceInCents);
        $this->assertSame(3998, $premier->lineTotalInCents);
        $this->assertNull($instantane->items[1]->productBrand);
        $this->assertSame(1650, $instantane->items[1]->lineTotalInCents);
    }

    public function testLInstantaneNeContientNiEntiteNiCollectionDoctrine(): void
    {
        $instantane = OrderEmailSnapshot::fromOrder($this->commande());

        $this->assertSame([], ParcoursObjets::interdites(ParcoursObjets::classes($instantane)), 'Graphe d\'objets : aucune entité ni collection.');

        $serialise = serialize($instantane);
        $this->assertSame([], ParcoursObjets::interdites(ParcoursObjets::classesSerialisees($serialise)), 'Chaîne sérialisée : aucune entité ni collection.');
        $this->assertStringNotContainsString('Collection', $serialise);
    }

    public function testLInstantaneSurvitAuxAllersRetoursDeSerialisation(): void
    {
        $instantane = OrderEmailSnapshot::fromOrder($this->commande());

        $this->assertEquals($instantane, unserialize(serialize($instantane)), 'L\'instantané doit être identique après désérialisation.');
    }
}
