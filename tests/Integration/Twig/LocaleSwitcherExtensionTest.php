<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use App\Twig\LocaleSwitcherExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Correctifs I1 (liste blanche de la query) et I2 (re-signature limitée) du sélecteur de langue,
 * testés au niveau de l'extension avec les vrais routeur et signeur du conteneur.
 */
final class LocaleSwitcherExtensionTest extends KernelTestCase
{
    private const ID = '0197f3a8-1b2c-7d4e-8f90-123456789abc';

    private function signeur(): UriSigner
    {
        return self::getContainer()->get(UriSigner::class);
    }

    /**
     * @param array<string, string> $routeParams
     *
     * @return array<string, string> locale => URL
     */
    private function alternates(string $url, string $route, array $routeParams): array
    {
        self::bootKernel();
        $requete = Request::create($url);
        $requete->attributes->set('_route', $route);
        $requete->attributes->set('_route_params', ['_locale' => 'fr', ...$routeParams]);
        $pile = new RequestStack();
        $pile->push($requete);

        $extension = new LocaleSwitcherExtension($pile, self::getContainer()->get(UrlGeneratorInterface::class), $this->signeur(), ['fr', 'en']);

        return $extension->localeAlternates();
    }

    /** @return array<int|string, string> */
    private function query(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return array_map(static fn (mixed $valeur): string => \is_string($valeur) ? $valeur : '', $query);
    }

    private function urlSuivi(?\DateTimeImmutable $echeance, string $route = '/fr/commande/%s/suivi'): string
    {
        $url = 'http://localhost'.\sprintf($route, self::ID);

        return $this->signeur()->sign($url, $echeance);
    }

    public function testLaQueryConserveSeulementLaListeBlanche(): void
    {
        $alternates = $this->alternates(
            '/fr/catalogue?page=2&categorie=hautbois&q=sax&tri=prix-croissant&_fragment=x&_hash=abc&_expiration=123&evil=1',
            'app_product_index',
            [],
        );

        $this->assertStringStartsWith('/en/catalogue?', $alternates['en']);
        $query = $this->query($alternates['en']);
        ksort($query);
        $this->assertSame(['categorie' => 'hautbois', 'page' => '2', 'q' => 'sax', 'tri' => 'prix-croissant'], $query, 'Seuls page, categorie, q et tri sont conservés.');
        $this->assertStringNotContainsString('evil', $alternates['fr']);
        $this->assertStringNotContainsString('_hash', $alternates['fr']);
    }

    public function testSansQueryLeLienEstPropre(): void
    {
        $alternates = $this->alternates('/fr/catalogue', 'app_product_index', []);

        $this->assertSame('/en/catalogue', $alternates['en']);
        $this->assertSame('/fr/catalogue', $alternates['fr']);
    }

    public function testRouteDeSuiviSigneeAvecEcheanceEstResigneeALaMemeEcheance(): void
    {
        $echeance = new \DateTimeImmutable('+3 hours');
        $url = $this->urlSuivi($echeance);

        $alternates = $this->alternates($url, 'app_order_track', ['id' => self::ID]);

        $this->assertStringContainsString('/en/commande/'.self::ID.'/suivi?', $alternates['en']);
        $queryFr = $this->query($url);
        $queryEn = $this->query($alternates['en']);
        $this->assertSame($queryFr['_expiration'], $queryEn['_expiration'], 'Même échéance.');
        $this->assertArrayHasKey('_hash', $queryEn);
        $this->assertNotSame($queryFr['_hash'], $queryEn['_hash'], 'La signature porte sur la nouvelle URL.');
        $this->assertTrue($this->signeur()->check($alternates['en']), 'Le lien re-signé doit être valide.');
    }

    public function testSignatureValideSansEcheanceRepliSurLAccueilDeLAutreLangue(): void
    {
        $alternates = $this->alternates($this->urlSuivi(null), 'app_order_track', ['id' => self::ID]);

        $this->assertSame('/en', $alternates['en'], 'Sans _expiration, jamais de re-signature : repli sur l\'accueil.');
        $this->assertSame('/fr', $alternates['fr']);
    }

    public function testRouteSigneeHorsListeBlancheRepliSurLAccueil(): void
    {
        $url = $this->signeur()->sign('http://localhost/fr/catalogue?q=sax', new \DateTimeImmutable('+1 hour'));

        $alternates = $this->alternates($url, 'app_product_index', []);

        $this->assertSame('/en', $alternates['en'], 'Une route signée hors liste blanche ne doit pas être re-signée.');
        $this->assertStringNotContainsString('_hash', $alternates['en']);
    }

    public function testSignatureInvalideNEstPasResigneeEtNeFuitRien(): void
    {
        $url = $this->urlSuivi(new \DateTimeImmutable('+3 hours'));
        $altere = (string) preg_replace('/(_hash=)./', '${1}0', $url);
        $this->assertNotSame($url, $altere);

        $alternates = $this->alternates($altere, 'app_order_track', ['id' => self::ID]);

        $this->assertSame('/en/commande/'.self::ID.'/suivi', $alternates['en'], 'Lien non signé, sans _hash ni _expiration.');
    }

    public function testRequeteNonRoutableRepliSurLAccueil(): void
    {
        $alternates = $this->alternates('/fr/catalogue?q=sax', 'app_product_index', []);
        $this->assertSame('/en/catalogue?q=sax', $alternates['en']);

        self::bootKernel();
        $pile = new RequestStack();
        $extension = new LocaleSwitcherExtension($pile, self::getContainer()->get(UrlGeneratorInterface::class), $this->signeur(), ['fr', 'en']);
        $this->assertSame(['fr' => '/fr', 'en' => '/en'], $extension->localeAlternates(), 'Sans requête : accueils.');
    }
}
