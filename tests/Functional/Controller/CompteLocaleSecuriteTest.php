<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Yaml\Yaml;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Correctif F1 : la règle `access_control` de `/compte` est bâtie sur `app.locale_requirement`.
 * Complète `LocalisationTest` (anonyme sur /fr|en/compte → connexion).
 */
final class CompteLocaleSecuriteTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLocaleNonPriseEnChargeSurCompteRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/de/compte');

        $this->assertResponseStatusCodeSame(404, '/de/compte ne correspond à aucune route.');
    }

    public function testRegleAccessControlDuCompteCorrespondAuxLanguesActivees(): void
    {
        static::bootKernel();
        $conteneur = static::getContainer();
        $config = Yaml::parseFile(\dirname(__DIR__, 3).'/config/packages/security.yaml');

        $regles = array_filter(
            $config['security']['access_control'],
            static fn (array $regle): bool => str_contains((string) $regle['path'], 'compte'),
        );
        $this->assertCount(1, $regles, 'Une seule règle access_control pour /compte.');
        $chemin = $conteneur->getParameterBag()->resolveValue(array_values($regles)[0]['path']);
        $this->assertIsString($chemin);
        $this->assertSame('ROLE_USER', array_values($regles)[0]['roles']);
        $this->assertStringContainsString($conteneur->getParameter('app.locale_requirement'), $chemin, 'La règle doit reprendre app.locale_requirement.');

        foreach ($conteneur->getParameter('kernel.enabled_locales') as $locale) {
            $this->assertSame(1, preg_match('#'.$chemin.'#', '/'.$locale.'/compte'), 'La règle doit couvrir /'.$locale.'/compte.');
            $this->assertSame(1, preg_match('#'.$chemin.'#', '/'.$locale.'/compte/commandes'), 'La règle doit couvrir les sous-chemins.');
        }
        $this->assertSame(0, preg_match('#'.$chemin.'#', '/de/compte'), 'Une langue non activée n\'est pas couverte.');
    }
}
