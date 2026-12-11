<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Passerelle factice : active par défaut (dev, test), mais DÉSACTIVÉE par défaut en prod
 * (l'activation y est explicite via APP_FAKE_PAYMENT_ENABLED, voir compose.prod.yaml).
 */
final class PasserelleFactiveConfigurationTest extends TestCase
{
    public function testValeurParDefautTrueHorsProdEtFalseEnProd(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3).'/config/services.yaml');

        $this->assertSame('true', $config['parameters']['env(APP_FAKE_PAYMENT_ENABLED)']);
        $this->assertSame('false', $config['when@prod']['parameters']['env(APP_FAKE_PAYMENT_ENABLED)']);
    }

    public function testEnvProdNeFigePasLaValeur(): void
    {
        $racine = \dirname(__DIR__, 3);

        foreach (['.env', '.env.prod'] as $fichier) {
            $this->assertStringNotContainsString('APP_FAKE_PAYMENT_ENABLED=', (string) file_get_contents($racine.'/'.$fichier), $fichier.' ne doit pas définir la variable (dump-env la figerait).');
        }
    }
}
