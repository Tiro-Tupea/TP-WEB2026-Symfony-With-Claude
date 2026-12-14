<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Accès au back-office : anonyme redirigé vers la connexion, ROLE_USER refusé (403), administrateur admis.
 */
final class AccesAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{0: string, 1: string}> méthode, chemin ({produit} et {commande} remplacés par un identifiant réel)
     */
    public static function pagesAdmin(): iterable
    {
        yield 'tableau de bord' => ['GET', '/admin'];
        yield 'liste des marques' => ['GET', '/admin/brand'];
        yield 'liste des catégories' => ['GET', '/admin/category'];
        yield 'liste des commandes' => ['GET', '/admin/order'];
        yield 'liste des produits' => ['GET', '/admin/product'];
        yield 'liste des utilisateurs' => ['GET', '/admin/user'];
        yield 'détail d\'une commande' => ['GET', '/admin/order/{commande}'];
        yield 'page de stock' => ['GET', '/admin/product/{produit}/stock'];
        yield 'transition de commande' => ['POST', '/admin/order/{commande}/transition/ship'];
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function pagesEnLecture(): iterable
    {
        foreach (self::pagesAdmin() as $nom => $page) {
            if ('GET' === $page[0]) {
                yield $nom => $page;
            }
        }
    }

    /** @return array{0: string, 1: string} [id produit, id commande] */
    private function donnees(): array
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->payee()->create();

        return [$produit->getId()->toRfc4122(), $commande->getId()->toRfc4122()];
    }

    private function chemin(string $modele): string
    {
        [$produit, $commande] = $this->donnees();

        return str_replace(['{produit}', '{commande}'], [$produit, $commande], $modele);
    }

    #[DataProvider('pagesAdmin')]
    public function testAnonymeEstRedirigeVersLaConnexion(string $methode, string $modele): void
    {
        $client = static::createClient();
        $chemin = $this->chemin($modele);

        $client->request($methode, $chemin);

        $this->assertResponseRedirects('/fr/connexion', null, \sprintf('%s %s doit rediriger l\'anonyme vers la connexion.', $methode, $modele));
    }

    #[DataProvider('pagesAdmin')]
    public function testUtilisateurSimpleEstRefuseEn403(string $methode, string $modele): void
    {
        $client = static::createClient();
        $chemin = $this->chemin($modele);
        $client->loginUser(UserFactory::createOne());

        $client->request($methode, $chemin);

        $this->assertResponseStatusCodeSame(403, \sprintf('%s %s doit être interdit à ROLE_USER.', $methode, $modele));
    }

    /** Les pages en lecture sont servies à l'administrateur (le POST de transition est couvert par CommandeAdminTest). */
    #[DataProvider('pagesEnLecture')]
    public function testAdministrateurAccedeAuxPagesEnLecture(string $methode, string $modele): void
    {
        $client = static::createClient();
        $chemin = $this->chemin($modele);
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request($methode, $chemin);

        $this->assertResponseIsSuccessful(\sprintf('%s %s doit répondre 200 à l\'administrateur.', $methode, $modele));
    }

    public function testAdministrateurSansJetonNePeutPasAppliquerUneTransition(): void
    {
        $client = static::createClient();
        $chemin = $this->chemin('/admin/order/{commande}/transition/ship');
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('POST', $chemin);

        $this->assertResponseRedirects(null, null, 'Sans jeton : retour au détail, pas d\'erreur serveur.');
    }

    public function testLienBackOfficeVisiblePourAdministrateur(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/fr');

        $this->assertSelectorExists('a[href="/admin"]', 'L\'administrateur doit voir le lien Back-office.');
        $this->assertAnySelectorTextContains('a', 'Back-office');
    }

    public function testLienBackOfficeAbsentPourClientConnecte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/admin"]', 'Un client ne doit pas voir le lien Back-office.');
    }

    public function testLienBackOfficeAbsentPourAnonyme(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/admin"]', 'Un anonyme ne doit pas voir le lien Back-office.');
    }
}
