<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lot 1 de l'ADR 0006 : préfixe /{_locale}, racine négociée, sécurité, sélecteur de langue.
 */
final class LocalisationTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testRacineSansEnteteRedirigeVersLeFrancais(): void
    {
        $client = static::createClient();
        // BrowserKit envoie « en-us » par défaut : on vide l'en-tête pour simuler son absence.
        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => '']);

        $this->assertResponseRedirects('/fr', 302, 'Sans Accept-Language, le repli est le français.');
    }

    public function testRacineAvecAcceptLanguageAnglaisRedirigeVersLAnglais(): void
    {
        $client = static::createClient();
        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9']);

        $this->assertResponseRedirects('/en', 302);
    }

    public function testRacineAvecLangueNonPriseEnChargeRedirigeVersLeFrancais(): void
    {
        $client = static::createClient();
        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'de']);

        $this->assertResponseRedirects('/fr', 302, 'Une langue non prise en charge retombe sur le français.');
    }

    public function testRacineDeclareVaryAcceptLanguageEtNePoseAucunCookie(): void
    {
        $client = static::createClient();
        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        $reponse = $client->getResponse();
        $this->assertStringContainsStringIgnoringCase('Accept-Language', (string) $reponse->headers->get('Vary'), 'La redirection varie selon Accept-Language.');
        $this->assertCount(0, $reponse->headers->getCookies(), 'Aucune session ne doit être démarrée sur la racine.');
    }

    public function testLocaleNonPriseEnChargeEtUrlSansPrefixeRepondent404(): void
    {
        $client = static::createClient();

        foreach (['/de/catalogue', '/catalogue', '/panier', '/compte'] as $url) {
            $client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404, \sprintf('« %s » doit répondre 404.', $url));
        }
    }

    public function testSlashFinalDeLaRacineLocaliseeRedirigeEn301(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/');

        $this->assertResponseRedirects('/fr', 301);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function localesProvider(): iterable
    {
        yield 'français' => ['fr'];
        yield 'anglais' => ['en'];
    }

    #[DataProvider('localesProvider')]
    public function testAccueilExposeLangueEtLiensHreflang(string $locale): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/'.$locale);

        $this->assertResponseIsSuccessful();
        $this->assertSame($locale, $crawler->filter('html')->attr('lang'), 'L\'attribut lang de <html> doit suivre la locale.');
        foreach (['fr', 'en'] as $autre) {
            $this->assertCount(1, $crawler->filter(\sprintf('link[rel="alternate"][hreflang="%s"][href$="/%s"]', $autre, $autre)), \sprintf('Lien hreflang %s attendu.', $autre));
        }
        $this->assertCount(1, $crawler->filter('link[rel="alternate"][hreflang="x-default"][href$="/fr"]'), 'x-default pointe vers le français.');
    }

    #[DataProvider('localesProvider')]
    public function testAnonymeSurCompteEstRedirigeVersLaConnexionDeLaMemeLangue(string $locale): void
    {
        $client = static::createClient();
        $client->request('GET', '/'.$locale.'/compte');

        $this->assertResponseRedirects('/'.$locale.'/connexion');
    }

    public function testClientConnecteAccedeAuCompteEnAnglais(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/en/compte');

        $this->assertResponseIsSuccessful('Le client connecté doit accéder à /en/compte.');
    }

    public function testBackOfficeResteProtegeSansPrefixeDeLocale(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        $this->assertResponseRedirects(null, 302, 'Un anonyme ne doit pas accéder à /admin.');
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');
        $this->assertResponseStatusCodeSame(403, 'Un client simple ne doit pas accéder à /admin.');
    }

    public function testSelecteurConserveLaQueryEtMarqueLaLangueActive(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['category' => CategoryFactory::createOne()]);

        $crawler = $client->request('GET', '/en/catalogue?tri=prix-croissant&q=sax');

        $this->assertResponseIsSuccessful();
        $lienFr = $crawler->filter('nav.locale-switcher a[hreflang="fr"]');
        $this->assertCount(1, $lienFr);
        $href = (string) $lienFr->attr('href');
        $this->assertStringStartsWith('/fr/catalogue?', $href);
        parse_str((string) parse_url($href, \PHP_URL_QUERY), $query);
        $this->assertSame('prix-croissant', $query['tri'] ?? null, 'Le tri doit être conservé.');
        $this->assertSame('sax', $query['q'] ?? null, 'La recherche doit être conservée.');
        $this->assertSame('false', $lienFr->attr('data-turbo'), 'Rechargement complet (Turbo désactivé).');

        $this->assertCount(1, $crawler->filter('nav.locale-switcher a[aria-current]'), 'Une seule langue est marquée active.');
        $this->assertSame('en', $crawler->filter('nav.locale-switcher a[aria-current]')->attr('hreflang'));
    }

    public function testPageDeSuiviSigneeProposeLAutreLangueAvecLaMemeEcheance(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->soumise()->create();
        $signeur = static::getContainer()->get(UriSigner::class);
        $url = $signeur->sign('http://localhost/fr/commande/'.$commande->getId()->toRfc4122().'/suivi', new \DateTimeImmutable('+3 hours'));
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $queryFr);

        $crawler = $client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $hrefEn = (string) $crawler->filter('nav.locale-switcher a[hreflang="en"]')->attr('href');

        $this->assertStringContainsString('/en/commande/'.$commande->getId()->toRfc4122().'/suivi', $hrefEn);
        parse_str((string) parse_url($hrefEn, \PHP_URL_QUERY), $queryEn);
        $this->assertSame($queryFr['_expiration'], $queryEn['_expiration'], 'Le changement de langue ne doit pas prolonger la validité.');
        $this->assertArrayHasKey('_hash', $queryEn);

        $client->request('GET', $hrefEn);
        $this->assertResponseIsSuccessful('Le lien signé de l\'autre langue doit répondre 200.');

        $altere = preg_replace('/(_hash=)./', '${1}0', $hrefEn);
        $client->request('GET', (string) $altere);
        $this->assertContains($client->getResponse()->getStatusCode(), [403, 404], 'Une signature altérée doit être refusée.');
    }

    public function testLocaleRequirementCorrespondAuxLanguesActivees(): void
    {
        static::bootKernel();
        $conteneur = static::getContainer();

        $attendu = implode('|', $conteneur->getParameter('kernel.enabled_locales'));
        $this->assertSame($attendu, $conteneur->getParameter('app.locale_requirement'), 'app.locale_requirement doit lister exactement framework.enabled_locales.');
    }

    public function testComposantLiveSeRendEnAnglais(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);

        $composant = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $composant->setRouteLocale('en');
        $composant->call('add');

        $this->assertSame(200, $composant->response()->getStatusCode(), 'Le composant Live doit répondre 200 sous la locale en.');
        $this->assertNotSame('', (string) $composant->response()->getContent());
    }
}
