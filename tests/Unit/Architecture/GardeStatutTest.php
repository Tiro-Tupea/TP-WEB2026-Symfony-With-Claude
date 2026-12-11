<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Le statut d'une commande ne change que par le workflow `order_process` (CLAUDE.md §4.3).
 */
final class GardeStatutTest extends TestCase
{
    /** @return list<string> chemins relatifs à src/ */
    private function fichiersPhp(): array
    {
        $racine = \dirname(__DIR__, 3).'/src';
        $fichiers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS)) as $fichier) {
            if ('php' === $fichier->getExtension()) {
                $fichiers[] = substr($fichier->getPathname(), \strlen($racine) + 1);
            }
        }
        $this->assertNotEmpty($fichiers, 'Aucun fichier source trouvé : le test serait vide.');

        return $fichiers;
    }

    public function testAucunSetStatusDansLeCode(): void
    {
        $racine = \dirname(__DIR__, 3).'/src/';
        foreach ($this->fichiersPhp() as $chemin) {
            $this->assertStringNotContainsString('setStatus(', (string) file_get_contents($racine.$chemin), \sprintf('« setStatus() » est interdit (%s) : passer par le workflow.', $chemin));
        }
    }

    public function testSetMarkingNEstAppeleQueParLeWorkflow(): void
    {
        $racine = \dirname(__DIR__, 3).'/src/';
        foreach ($this->fichiersPhp() as $chemin) {
            if ('Entity/Order.php' === $chemin) {
                continue;
            }
            $this->assertStringNotContainsString('->setMarking(', (string) file_get_contents($racine.$chemin), \sprintf('Appel direct à setMarking() interdit (%s).', $chemin));
        }
    }
}
