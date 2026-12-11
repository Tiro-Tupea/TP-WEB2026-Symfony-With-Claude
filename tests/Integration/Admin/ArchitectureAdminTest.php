<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Garde-fous d'architecture du back-office : aucun contrôleur d'administration sans contrôle d'accès,
 * aucune route d'administration hors du préfixe /admin (couvert par l'access_control).
 */
final class ArchitectureAdminTest extends KernelTestCase
{
    private const NAMESPACE_ADMIN = 'App\\Controller\\Admin\\';

    /** @return list<class-string> */
    private function controleursAdmin(): array
    {
        $classes = [];
        foreach (glob(\dirname(__DIR__, 3).'/src/Controller/Admin/*.php') ?: [] as $fichier) {
            $classe = self::NAMESPACE_ADMIN.basename($fichier, '.php');
            if (class_exists($classe) && !(new \ReflectionClass($classe))->isTrait()) {
                $classes[] = $classe;
            }
        }

        return $classes;
    }

    public function testLesControleursAdminSontDecouverts(): void
    {
        $this->assertGreaterThanOrEqual(6, \count($this->controleursAdmin()), 'Tableau de bord et 5 CRUD attendus.');
    }

    public function testChaqueControleurAdminExigeRoleAdminEtAuthentificationComplete(): void
    {
        foreach ($this->controleursAdmin() as $classe) {
            $attributs = array_map(
                static fn (\ReflectionAttribute $a): mixed => $a->newInstance()->attribute,
                (new \ReflectionClass($classe))->getAttributes(IsGranted::class),
            );

            $this->assertContains('ROLE_ADMIN', $attributs, \sprintf('%s doit porter #[IsGranted(\'ROLE_ADMIN\')].', $classe));
            $this->assertContains('IS_AUTHENTICATED_FULLY', $attributs, \sprintf('%s doit porter #[IsGranted(\'IS_AUTHENTICATED_FULLY\')].', $classe));
        }
    }

    public function testToutesLesRoutesDesControleursAdminCommencentParAdmin(): void
    {
        self::bootKernel();
        $routes = self::getContainer()->get('router')->getRouteCollection();

        $verifiees = 0;
        foreach ($routes as $nom => $route) {
            $controleur = (string) $route->getDefault('_controller');
            if (!str_starts_with($controleur, self::NAMESPACE_ADMIN)) {
                continue;
            }
            ++$verifiees;
            $this->assertStringStartsWith('/admin', $route->getPath(), \sprintf('La route « %s » (%s) doit être sous /admin.', $nom, $controleur));
        }

        $this->assertGreaterThan(10, $verifiees, 'Des routes d\'administration doivent avoir été inspectées.');
    }

    public function testAucuneRouteSousAdminNAppartientAUnControleurHorsAdmin(): void
    {
        self::bootKernel();
        foreach (self::getContainer()->get('router')->getRouteCollection() as $nom => $route) {
            if (!str_starts_with($route->getPath(), '/admin')) {
                continue;
            }
            $controleur = (string) $route->getDefault('_controller');
            // Pages internes d'EasyAdmin (ex. kit d'interface, environnement de dev seulement) : couvertes par l'access_control ^/admin.
            if (str_starts_with($controleur, 'EasyCorp\\Bundle\\EasyAdminBundle\\')) {
                continue;
            }
            $this->assertStringStartsWith(self::NAMESPACE_ADMIN, $controleur, \sprintf('La route « %s » sous /admin doit pointer vers un contrôleur d\'administration protégé.', $nom));
        }
    }
}
