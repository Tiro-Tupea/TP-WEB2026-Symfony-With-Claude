<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Passerelle factice désactivable par configuration (APP_FAKE_PAYMENT_ENABLED=false).
 */
final class PaiementDesactiveTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        unset($_SERVER['APP_FAKE_PAYMENT_ENABLED'], $_ENV['APP_FAKE_PAYMENT_ENABLED']);
        parent::tearDown();
    }

    public function testPasserelleDesactiveRepond404MemePourLeProprietaireDUneCommandeAPayer(): void
    {
        $_SERVER['APP_FAKE_PAYMENT_ENABLED'] = $_ENV['APP_FAKE_PAYMENT_ENABLED'] = 'false';
        $client = static::createClient();
        $client->catchExceptions(true);
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->soumise()->create();
        $client->loginUser($proprietaire);

        $client->request('GET', '/fr/paiement/'.$commande->getId()->toRfc4122());
        $this->assertResponseStatusCodeSame(404);

        $client->request('POST', '/fr/paiement/'.$commande->getId()->toRfc4122().'/succes');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPasserelleActiveParDefaut(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->soumise()->create();
        $client->loginUser($proprietaire);

        $client->request('GET', '/fr/paiement/'.$commande->getId()->toRfc4122());

        $this->assertResponseIsSuccessful();
        $this->assertTrue(static::getContainer()->getParameter('app.fake_payment_enabled'));
    }
}
