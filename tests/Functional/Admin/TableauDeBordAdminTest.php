<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class TableauDeBordAdminTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    public function testLesCompteursAfficheLesCommandesPayeesEtEnAttente(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['stock' => 50]);
        OrderFactory::new()->avecLignes([[$produit, 1]])->payee()->many(2)->create();
        OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->many(3)->create();
        OrderFactory::new()->avecLignes([[$produit, 1]])->annulee()->create();

        $client->request('GET', '/admin');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('[data-stat="to-ship"]', '2', 'Commandes payées à expédier.');
        $this->assertSelectorTextSame('[data-stat="pending-payment"]', '3', 'Commandes en attente de paiement.');
        $this->assertSelectorExists('[data-stat="latest-orders"]');
    }

    public function testStockBasListeLesProduitsActifsAuSeuilDeTroisOuMoins(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        ProductFactory::createOne(['name' => 'Produit-épuisé', 'stock' => 0]);
        ProductFactory::createOne(['name' => 'Produit-au-seuil', 'stock' => 3]);
        ProductFactory::createOne(['name' => 'Produit-confortable', 'stock' => 4]);
        ProductFactory::createOne(['name' => 'Produit-inactif-bas', 'stock' => 1, 'isActive' => false]);

        $client->request('GET', '/admin');

        $this->assertSelectorTextContains('[data-stat="low-stock"]', 'Produit-épuisé');
        $this->assertSelectorTextContains('[data-stat="low-stock"]', 'Produit-au-seuil');
        $this->assertSelectorTextNotContains('[data-stat="low-stock"]', 'Produit-confortable');
        $this->assertSelectorTextNotContains('[data-stat="low-stock"]', 'Produit-inactif-bas');
    }

    public function testSansStockBasLeTableauDeBordLeIndique(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        ProductFactory::createOne(['stock' => 10]);

        $client->request('GET', '/admin');

        $this->assertSelectorNotExists('[data-stat="low-stock"]');
        $this->assertSelectorTextContains('body', 'Aucun produit actif en stock bas');
    }
}
