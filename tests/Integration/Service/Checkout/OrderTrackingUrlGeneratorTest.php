<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Checkout;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\Checkout\OrderTrackingUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderTrackingUrlGeneratorTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testGenerationHorsRequeteEnFrancaisParDefautEtSignee(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();
        $generateur = static::getContainer()->get(OrderTrackingUrlGenerator::class);

        $url = $generateur->generate($commande);

        $this->assertMatchesRegularExpression('#/fr/commande/'.$commande->getId()->toRfc4122().'/suivi\?#', $url);
        $this->assertTrue(static::getContainer()->get(UriSigner::class)->check($url), 'L\'URL doit être signée.');
    }

    public function testGenerationAvecLocaleAnglaiseExplicite(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();
        $generateur = static::getContainer()->get(OrderTrackingUrlGenerator::class);

        $url = $generateur->generate($commande, 'en');

        $this->assertStringContainsString('/en/commande/'.$commande->getId()->toRfc4122().'/suivi', $url);
        $this->assertTrue(static::getContainer()->get(UriSigner::class)->check($url), 'L\'URL doit être signée.');
    }

    public function testEcheanceExplicite(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();
        $generateur = static::getContainer()->get(OrderTrackingUrlGenerator::class);
        $echeance = new \DateTimeImmutable('+2 days');

        $url = $generateur->generate($commande, 'fr', $echeance);

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $this->assertSame((string) $echeance->getTimestamp(), $query['_expiration'], 'L\'échéance fournie doit être signée.');
        $this->assertTrue(static::getContainer()->get(UriSigner::class)->checkRequest(Request::create($url)));
    }
}
