<?php

declare(strict_types=1);

namespace App\Tests\Integration\Doctrine;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\VatRate;
use App\Factory\BrandFactory;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\TrouveEntites;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Vérifie le mapping réel (base `app_test`) : persistance, UUIDv7, snapshot, clés étrangères, colonnes UNSIGNED.
 */
final class ModeleDoctrineTest extends KernelTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get('doctrine.orm.entity_manager');
    }

    private function connexion(): Connection
    {
        return $this->em()->getConnection();
    }

    public function testCommandeEtLignesSontPersisteesEtRelues(): void
    {
        $produit = ProductFactory::createOne(['priceInCents' => 1999, 'stock' => 10]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->soumise()->create();
        $id = $commande->getId();

        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $id);

        $this->assertNotNull($relue);
        $this->assertNotSame($commande, $relue, 'L\'entité doit être relue depuis la base.');
        $this->assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        $this->assertCount(1, $relue->getItems());
        $this->assertSame(3998, $relue->getSubtotalInCents());
        $this->assertSame($commande->getTotalInCents(), $relue->getTotalInCents());
        $this->assertSame($commande->getTotalTaxInCents(), $relue->getTotalTaxInCents());
        $this->assertSame('BE', $relue->getShippingAddress()->getCountryCode());
        $this->assertSame($commande->getShippingAddress()->getLine1(), $relue->getShippingAddress()->getLine1());
    }

    public function testLesIdentifiantsSontDesUuidV7(): void
    {
        $produit = ProductFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->create();
        $client = UserFactory::createOne();

        $this->em()->clear();

        $categorie = $produit->getCategory();
        $marque = $produit->getBrand();
        $this->assertNotNull($categorie);
        $this->assertNotNull($marque);

        $this->assertInstanceOf(UuidV7::class, $this->trouver(Product::class, $produit->getId())->getId(), 'Product doit utiliser un UUIDv7.');
        $this->assertInstanceOf(UuidV7::class, $this->trouver(Order::class, $commande->getId())->getId(), 'Order doit utiliser un UUIDv7.');
        $this->assertInstanceOf(UuidV7::class, $this->trouver(User::class, $client->getId())->getId(), 'User doit utiliser un UUIDv7.');
        $this->assertInstanceOf(UuidV7::class, $this->trouver(Category::class, $categorie->getId())->getId(), 'Category doit utiliser un UUIDv7.');
        $this->assertInstanceOf(UuidV7::class, $this->trouver(Brand::class, $marque->getId())->getId(), 'Brand doit utiliser un UUIDv7.');
    }

    public function testLesUuidV7SontChronologiques(): void
    {
        $premier = ProductFactory::createOne();
        usleep(2000);
        $second = ProductFactory::createOne();

        $this->assertLessThan(0, strcmp($premier->getId()->toRfc4122(), $second->getId()->toRfc4122()));
    }

    public function testLeSnapshotDeLigneResisteALaModificationDuProduitEnBase(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Flûte traversière', 'priceInCents' => 29900, 'vatRate' => VatRate::Standard]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();
        $idCommande = $commande->getId();

        $produit->setName('Renommée')->setPriceInCents(1)->setVatRate(VatRate::Zero);
        $this->em()->flush();
        $this->em()->clear();

        /** @var OrderItem $ligne */
        $ligne = $this->trouver(Order::class, $idCommande)->getItems()->first();
        $this->assertSame('Flûte traversière', $ligne->getProductName());
        $this->assertSame(29900, $ligne->getUnitPriceInCents());
        $this->assertSame(2100, $ligne->getVatRateBasisPoints());
        $this->assertSame('Renommée', $ligne->getProduct()?->getName());
    }

    public function testSupprimerLeProduitMetLaLigneAuNullEtConserveLeSnapshot(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Saxophone alto', 'priceInCents' => 99900]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();
        $idCommande = $commande->getId();

        $this->em()->clear();
        $this->em()->remove($this->trouver(Product::class, $produit->getId()));
        $this->em()->flush();
        $this->em()->clear();

        /** @var OrderItem $ligne */
        $ligne = $this->trouver(Order::class, $idCommande)->getItems()->first();
        $this->assertNull($ligne->getProduct(), 'product_id doit passer à NULL (ON DELETE SET NULL).');
        $this->assertSame('Saxophone alto', $ligne->getProductName());
        $this->assertSame(99900, $ligne->getUnitPriceInCents());
    }

    public function testSupprimerLeClientMetLaCommandeAuNullEtConserveLesCoordonnees(): void
    {
        $client = UserFactory::createOne(['email' => 'marie@example.com', 'firstName' => 'Marie']);
        $produit = ProductFactory::createOne();
        $commande = OrderFactory::new()->pour($client)->avecLignes([[$produit, 1]])->soumise()->create();
        $idCommande = $commande->getId();

        $this->em()->clear();
        $this->em()->remove($this->trouver(User::class, $client->getId()));
        $this->em()->flush();
        $this->em()->clear();

        $relue = $this->trouver(Order::class, $idCommande);
        $this->assertNull($relue->getCustomer(), 'customer_id doit passer à NULL (ON DELETE SET NULL).');
        $this->assertTrue($relue->isGuest());
        $this->assertSame('marie@example.com', $relue->getCustomerEmail());
        $this->assertSame('Marie', $relue->getCustomerFirstName());
    }

    public function testSupprimerLaCommandeSupprimeSesLignes(): void
    {
        $produit = ProductFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->create();
        $idCommande = $commande->getId();
        $this->assertSame(1, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM order_item'));

        $this->em()->remove($this->trouver(Order::class, $idCommande));
        $this->em()->flush();

        $this->assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM order_item'));
    }

    public function testUneCategorieAvecProduitsNePeutPasEtreSupprimee(): void
    {
        $produit = ProductFactory::createOne();
        $categorie = $produit->getCategory();
        $this->assertNotNull($categorie);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->connexion()->executeStatement('DELETE FROM category WHERE id = ?', [$categorie->getId()->toBinary()]);
    }

    public function testUneMarqueAvecProduitsNePeutPasEtreSupprimee(): void
    {
        $produit = ProductFactory::createOne();
        $marque = $produit->getBrand();
        $this->assertNotNull($marque);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->connexion()->executeStatement('DELETE FROM brand WHERE id = ?', [$marque->getId()->toBinary()]);
    }

    public function testUneMarqueSansProduitPeutEtreSupprimee(): void
    {
        $marque = BrandFactory::createOne();
        $categorie = CategoryFactory::createOne();

        $this->em()->remove($this->trouver(Brand::class, $marque->getId()));
        $this->em()->remove($this->trouver(Category::class, $categorie->getId()));
        $this->em()->flush();

        $this->assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM brand'));
    }

    public function testLesColonnesDeMontantSontUnsigned(): void
    {
        $colonnes = [
            'product' => ['price_in_cents', 'stock'],
            'order_item' => ['unit_price_in_cents', 'tax_in_cents', 'quantity'],
            'customer_order' => ['subtotal_in_cents', 'shipping_in_cents', 'shipping_tax_in_cents', 'total_tax_in_cents', 'total_excl_tax_in_cents', 'total_in_cents'],
        ];

        foreach ($colonnes as $table => $noms) {
            foreach ($noms as $nom) {
                $type = (string) $this->connexion()->fetchOne(
                    'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$table, $nom],
                );
                $this->assertStringContainsString('unsigned', strtolower($type), \sprintf('%s.%s doit être UNSIGNED (type réel : %s).', $table, $nom, $type));
                $this->assertStringStartsWith('int', strtolower($type), \sprintf('%s.%s doit être un entier, jamais un flottant ou décimal.', $table, $nom));
            }
        }
    }

    public function testAucuneColonneFlottanteOuDecimaleDansLeSchema(): void
    {
        $nombre = (int) $this->connexion()->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('float','double','decimal')",
        );

        $this->assertSame(0, $nombre, 'Aucun montant ne doit être stocké en float/double/decimal.');
    }

    public function testLaReferenceDeCommandeEstUnique(): void
    {
        $produit = ProductFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->create();
        $doublon = new Order($commande->getReference(), 'x@example.com', 'X', 'Y', $commande->getShippingAddress());

        $this->em()->persist($doublon);
        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $this->em()->flush();
    }
}
