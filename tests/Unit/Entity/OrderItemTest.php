<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Brand;
use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\VatRate;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    private function produit(): Product
    {
        $marque = (new Brand())->setName('Yamaha')->setSlug('yamaha');

        return (new Product())
            ->setName('Clarinette Sib')
            ->setBrand($marque)
            ->setPriceInCents(1999)
            ->setVatRate(VatRate::Standard)
            ->setStock(10)
            ->setImageFilename('demo/clarinettes.png');
    }

    private function commande(): Order
    {
        return new Order('CMD-20261211-ABCDEF', 'jean@example.com', 'Jean', 'Dupont', new Address('Jean Dupont', 'Rue 1', null, '1000', 'Bruxelles'));
    }

    public function testLeSnapshotCopieLesDonneesDuProduit(): void
    {
        $ligne = $this->commande()->addItem($this->produit(), 3);

        $this->assertSame('Clarinette Sib', $ligne->getProductName());
        $this->assertSame('Yamaha', $ligne->getProductBrand());
        $this->assertSame('demo/clarinettes.png', $ligne->getProductImage());
        $this->assertSame(1999, $ligne->getUnitPriceInCents());
        $this->assertSame(2100, $ligne->getVatRateBasisPoints());
        $this->assertSame(3, $ligne->getQuantity());
    }

    public function testLeSnapshotResisteAuxModificationsDuProduit(): void
    {
        $produit = $this->produit();
        $ligne = $this->commande()->addItem($produit, 2);

        $produit->setName('Autre nom')->setPriceInCents(5000)->setVatRate(VatRate::Zero)->setImageFilename(null)->setBrand(null);

        $this->assertSame('Clarinette Sib', $ligne->getProductName());
        $this->assertSame('Yamaha', $ligne->getProductBrand());
        $this->assertSame('demo/clarinettes.png', $ligne->getProductImage());
        $this->assertSame(1999, $ligne->getUnitPriceInCents());
        $this->assertSame(2100, $ligne->getVatRateBasisPoints());
        $this->assertSame(3998, $ligne->getLineTotalInCents());
        $this->assertSame(694, $ligne->getTaxInCents(), 'La TVA de la ligne reste celle calculée à l\'achat (3998 TTC à 21 %).');
    }

    public function testProduitSansMarqueNiImageDonneUnSnapshotNul(): void
    {
        $produit = (new Product())->setName('Anche')->setPriceInCents(500)->setStock(1);
        $ligne = $this->commande()->addItem($produit, 1);

        $this->assertNull($ligne->getProductBrand());
        $this->assertNull($ligne->getProductImage());
    }

    public function testLesTotauxDeLigneSontEnCentimesEntiers(): void
    {
        $ligne = $this->commande()->addItem($this->produit(), 3);

        $this->assertSame(5997, $ligne->getLineTotalInCents());
        $this->assertSame(1041, $ligne->getTaxInCents(), 'TVA sur la ligne entière (5997 * 2100 / 12100 = 1040,9...).');
        $this->assertSame(4956, $ligne->getLineTotalExclTaxInCents());
    }

    public function testLaTvaEstExtraiteSurLaLigneEtNonSurLUnite(): void
    {
        $produit = (new Product())->setName('Anche')->setPriceInCents(3)->setVatRate(VatRate::Standard)->setStock(10);
        $ligne = $this->commande()->addItem($produit, 10);

        $this->assertSame(5, $ligne->getTaxInCents(), '30 centimes TTC à 21 % = 5,2 : 5 (et non 10 x 1).');
    }

    public function testAucunSetterNEstExpose(): void
    {
        foreach ((new \ReflectionClass(OrderItem::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $methode) {
            $this->assertStringStartsNotWith('set', $methode->getName(), 'OrderItem est une archive immuable.');
        }
    }

    public function testLaLigneEstRattacheeALaCommande(): void
    {
        $commande = $this->commande();
        $ligne = $commande->addItem($this->produit(), 1);

        $this->assertSame($commande, $ligne->getOrder());
        $this->assertTrue($commande->getItems()->contains($ligne));
    }
}
