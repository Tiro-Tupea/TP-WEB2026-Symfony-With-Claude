<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mail;

use App\Entity\Order;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Mail\OrderEmailSnapshot;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Régression M1 : une commande rechargée sans toucher aux articles (collection non initialisée)
 * doit donner un instantané complet.
 */
final class OrderEmailSnapshotRechargementTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testCommandeRechargeeApresClearDonneLesArticles(): void
    {
        $commande = OrderFactory::new()
            ->avecLignes([[ProductFactory::createOne(['name' => 'Hautbois', 'priceInCents' => 1250, 'stock' => 5]), 2]])
            ->payee()->create();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $rechargee = $em->find(Order::class, $commande->getId());
        $this->assertNotNull($rechargee);
        $articles = $rechargee->getItems();
        $this->assertInstanceOf(PersistentCollection::class, $articles);
        $this->assertFalse($articles->isInitialized(), 'Pré-condition : collection non initialisée.');

        $instantane = OrderEmailSnapshot::fromOrder($rechargee);

        $this->assertCount(1, $instantane->items, 'Les articles doivent être chargés dans l\'instantané.');
        $this->assertSame('Hautbois', $instantane->items[0]->productName);
        $this->assertSame(1250, $instantane->items[0]->unitPriceInCents);
        $this->assertSame(2500, $instantane->items[0]->lineTotalInCents);
    }
}
