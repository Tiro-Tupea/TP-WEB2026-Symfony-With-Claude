<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Product;
use App\Enum\VatRate;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CsrfAssistant;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Back-office produits : création, édition (sans écrasement du stock), ajustement du stock, images, suppression.
 */
final class ProduitAdminTest extends WebTestCase
{
    use CsrfAssistant;

    use Factories;
    use ResetDatabase;
    use TrouveEntites;

    /** Préfixe des fichiers créés par ces tests (nettoyés dans tearDown). */
    private const PREFIXE = 'testadmin-';

    /** PNG 1x1 valide. */
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function tearDown(): void
    {
        foreach (glob($this->dossierImages().'/'.self::PREFIXE.'*') ?: [] as $fichier) {
            @unlink($fichier);
        }
        foreach (glob(sys_get_temp_dir().'/'.self::PREFIXE.'*') ?: [] as $fichier) {
            @unlink($fichier);
        }
        parent::tearDown();
    }

    private function dossierImages(): string
    {
        return \dirname(__DIR__, 3).'/public/uploads/products';
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function connecterAdmin(KernelBrowser $client): void
    {
        $client->loginUser(UserFactory::new()->admin()->create());
    }

    private function pngTemporaire(string $nom): string
    {
        $chemin = sys_get_temp_dir().'/'.self::PREFIXE.$nom;
        file_put_contents($chemin, base64_decode(self::PNG_BASE64, true));

        return $chemin;
    }

    private function relire(Product $produit): Product
    {
        $this->em()->clear();

        return $this->trouver(Product::class, $produit->getId());
    }

    private function relireOuNull(Product $produit): ?Product
    {
        $this->em()->clear();

        return $this->em()->find(Product::class, $produit->getId());
    }

    // ---------------------------------------------------------------- création

    public function testCreationConvertitLePrixSaisiEnCentimesEntiers(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', '/admin/product/new');
        $formulaire = $crawler->filter('form#new-Product-form')->form();
        $formulaire['Product[name]'] = 'Hautbois de conservatoire';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = '19,99';
        $formulaire['Product[vatRate]'] = (string) array_search(VatRate::Reduced, VatRate::cases(), true);
        $formulaire['Product[stock]'] = '7';
        $client->submit($formulaire);

        $this->assertResponseRedirects(null, null, 'La création doit rediriger (formulaire valide).');
        $produit = $this->em()->getRepository(Product::class)->findOneBy(['name' => 'Hautbois de conservatoire']);
        $this->assertNotNull($produit, 'Le produit doit être créé.');
        $this->assertSame(1999, $produit->getPriceInCents(), 'Le prix 19,99 doit valoir exactement 1999 centimes (int, sans flottant).');
        $this->assertSame(VatRate::Reduced, $produit->getVatRate());
        $this->assertSame(7, $produit->getStock(), 'Le stock initial est saisi à la création.');
    }

    public function testCreationAvecUnPrixAuPointDecimalNEstJamaisMalConvertie(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', '/admin/product/new');
        $formulaire = $crawler->filter('form#new-Product-form')->form();
        $formulaire['Product[name]'] = 'Flûte piccolo';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = '19.99';
        $formulaire['Product[stock]'] = '1';
        $client->submit($formulaire);

        $produit = $this->em()->getRepository(Product::class)->findOneBy(['name' => 'Flûte piccolo']);
        if (null !== $produit) {
            $this->assertSame(1999, $produit->getPriceInCents(), 'Si la saisie « 19.99 » est acceptée, elle doit valoir exactement 1999.');
        } else {
            $this->assertResponseStatusCodeSame(422, 'Sinon la saisie doit être refusée par le formulaire, jamais mal convertie.');
        }
    }

    public function testCreationAvecUnPngEnregistreLImageSurLeDisque(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();

        $crawler = $client->request('GET', '/admin/product/new');
        $formulaire = $crawler->filter('form#new-Product-form')->form();
        $formulaire['Product[name]'] = 'Saxophone alto';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = '1500,00';
        $formulaire['Product[stock]'] = '2';
        $champFichier = $formulaire['Product[imageFile][file]'];
        $this->assertInstanceOf(FileFormField::class, $champFichier);
        $champFichier->upload($this->pngTemporaire('photo.png'));
        $client->submit($formulaire);

        $this->assertResponseRedirects();
        $produit = $this->em()->getRepository(Product::class)->findOneBy(['name' => 'Saxophone alto']);
        $this->assertNotNull($produit);
        $this->assertNotNull($produit->getImageFilename(), 'Le nom du fichier doit être enregistré.');
        // Audit étape 12 (B4) : nom aléatoire, le nom d'origine n'est pas conservé ; extension déduite du type MIME.
        $this->assertStringNotContainsString('photo', $produit->getImageFilename());
        $this->assertMatchesRegularExpression('/^[0-9a-f]+\.png$/', $produit->getImageFilename());
        $this->assertFileExists($this->dossierImages().'/'.$produit->getImageFilename(), 'Le fichier doit être présent sur le disque.');
        // Le nom étant aléatoire, le nettoyage par préfixe de tearDown() ne le couvre pas : on le supprime ici.
        @unlink($this->dossierImages().'/'.$produit->getImageFilename());
        $this->assertSame(150000, $produit->getPriceInCents());
    }

    // ----------------------------------------------------------------- édition

    public function testLeFormulaireDEditionNeContientPasLeChampStock(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 9]);

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('[name="Product[stock]"]'), 'Le stock ne doit pas être éditable en édition.');
        $this->assertCount(1, $crawler->filter('[name="Product[priceInCents]"]'));
    }

    /** Lost update : un paiement décrémente le stock pendant que l'admin édite le prix. */
    public function testEditionDuPrixConserveLeStockDecrementeEntreTemps(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 5000]);

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form#edit-Product-form')->form();

        // Pendant que le formulaire est ouvert : une vente décrémente le stock.
        $this->em()->clear();
        $this->trouver(Product::class, $produit->getId())->decreaseStock(2);
        $this->em()->flush();

        $formulaire['Product[priceInCents]'] = '49,90';
        $client->submit($formulaire);

        $this->assertResponseRedirects();
        $relu = $this->relire($produit);
        $this->assertSame(4990, $relu->getPriceInCents(), 'Le nouveau prix doit être enregistré.');
        $this->assertSame(8, $relu->getStock(), 'Le stock décrémenté entre-temps ne doit pas être écrasé.');
    }

    // ------------------------------------------------------- ajustement de stock

    private function ajuster(KernelBrowser $client, Product $produit, string $delta, ?string $jeton = null): void
    {
        $url = '/admin/product/'.$produit->getId()->toRfc4122().'/stock';
        // Le jeton est toujours lu dans la page (mécanisme CSRF susceptible d'évoluer).
        $jetonPage = $client->request('GET', $url)->filter('input[name="stock_adjustment[_token]"]')->attr('value');
        $client->request('POST', $url, [
            'stock_adjustment' => ['delta' => $delta, '_token' => $jeton ?? $jetonPage],
        ]);
    }

    public function testAjusterLeStockAvecUneEntreeEtUneSortie(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 10]);

        $this->ajuster($client, $produit, '5');
        $this->assertResponseRedirects();
        $this->assertSame(15, $this->relire($produit)->getStock(), 'Entrée de 5 unités.');

        $this->ajuster($client, $produit, '-3');
        $this->assertResponseRedirects();
        $this->assertSame(12, $this->relire($produit)->getStock(), 'Sortie de 3 unités.');
        $client->followRedirect();
        $this->assertAnySelectorTextContains('.alert-success, .flash-success, [class*="success"]', 'mis à jour');
    }

    public function testAjustementRendantLeStockNegatifAfficheUneErreurEtLaisseLeStock(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 2]);

        $this->ajuster($client, $produit, '-3');

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertAnySelectorTextContains('[class*="danger"]', 'Stock insuffisant');
        $this->assertSame(2, $this->relire($produit)->getStock(), 'Le stock doit rester inchangé.');
    }

    public function testAjustementDeZeroEstRefuseParLaValidation(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 2]);

        $this->ajuster($client, $produit, '0');

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('body', 'ne peut pas être nulle');
        $this->assertSame(2, $this->relire($produit)->getStock());
    }

    public function testAjustementSansJetonCsrfValideEstRefuse(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 2]);

        $this->ajuster($client, $produit, '4', $this->jetonCsrfInvalide());

        $this->assertResponseStatusCodeSame(422, 'Un jeton CSRF invalide rend le formulaire invalide.');
        $this->assertSame(2, $this->relire($produit)->getStock(), 'Aucun ajustement sans jeton valide.');
    }

    public function testAjustementDeStockSurProduitInexistantRepond404(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);

        $client->request('GET', '/admin/product/01a264c8-8989-7747-9758-9a334e70e0c2/stock');

        $this->assertResponseStatusCodeSame(404);
    }

    // ------------------------------------------------------------------ images

    public function testRemplacerLImageDUnProduitCommandeLaisseLAncienFichier(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $ancien = self::PREFIXE.'ancienne.png';
        copy($this->pngTemporaire('source.png'), $this->dossierImages().'/'.$ancien);
        $produit = ProductFactory::createOne(['stock' => 5, 'imageFilename' => $ancien]);
        OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();
        // La date de mise à jour est stockée à la seconde : on la vieillit pour que le remplacement seul soit détecté comme modification.
        $this->em()->getConnection()->executeStatement("UPDATE product SET updated_at = '2020-01-01 00:00:00'");

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form#edit-Product-form')->form();
        $champFichier = $formulaire['Product[imageFile][file]'];
        $this->assertInstanceOf(FileFormField::class, $champFichier);
        $champFichier->upload($this->pngTemporaire('nouvelle.png'));
        $client->submit($formulaire);

        $this->assertResponseRedirects();
        $relu = $this->relire($produit);
        $this->assertNotSame($ancien, $relu->getImageFilename(), 'L\'image doit avoir été remplacée.');
        $this->assertFileExists($this->dossierImages().'/'.$relu->getImageFilename());
        $this->assertFileExists($this->dossierImages().'/'.$ancien, 'L\'ancien fichier (référencé par le snapshot de commande) doit subsister.');
        // Nom aléatoire (B4) : hors du nettoyage par préfixe de tearDown(), on supprime le nouveau fichier ici.
        @unlink($this->dossierImages().'/'.$relu->getImageFilename());
    }

    public function testSupprimerUnProduitNonCommandeAImageDemoLaisseLeFichier(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $fichierDemo = $this->dossierImages().'/demo/hautbois.png';
        $this->assertFileExists($fichierDemo, 'Prérequis : image de démo versionnée.');
        $produit = ProductFactory::createOne(['imageFilename' => 'demo/hautbois.png']);

        $this->supprimer($client, $produit);

        $this->assertNull($this->em()->find(Product::class, $produit->getId()), 'Le produit doit être supprimé.');
        $this->assertFileExists($fichierDemo, 'L\'image de démo partagée ne doit jamais être effacée.');
    }

    // ------------------------------------------------------------- suppression

    /** Supprime par la voie native d'EasyAdmin : jeton pris sur la page détail, POST sur /delete. */
    private function supprimer(KernelBrowser $client, Product $produit): void
    {
        $id = $produit->getId()->toRfc4122();
        $crawler = $client->request('GET', '/admin/product/'.$id);
        $jeton = $crawler->filter('input[name="token"]')->attr('value');
        $client->request('POST', '/admin/product/'.$id.'/delete', ['token' => $jeton]);
    }

    public function testSupprimerUnProduitReferenceParUneCommandeEstRefuse(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['stock' => 5]);
        OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();

        $this->supprimer($client, $produit);

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertAnySelectorTextContains('[class*="danger"]', 'figure dans des commandes');
        $this->assertNotNull($this->relireOuNull($produit), 'Le produit commandé doit toujours exister.');
    }

    public function testSupprimerUnProduitNonReferenceLeSupprime(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne();

        $this->supprimer($client, $produit);

        $this->assertResponseRedirects();
        $this->assertNull($this->em()->find(Product::class, $produit->getId()), 'Le produit libre doit être supprimé.');
    }

    public function testSuppressionParLotEstIndisponible(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne();

        $client->request('POST', '/admin/product/batch-delete', [
            'batchActionName' => 'batchDelete',
            'batchActionUrl' => '/admin/product/batch-delete',
            'batchActionEntityFqcn' => Product::class,
            'entityFqcn' => Product::class,
            'batchActionEntityIds' => [$produit->getId()->toRfc4122()],
            'batchActionCsrfToken' => $this->jetonCsrfValide($client),
        ]);

        $this->assertResponseStatusCodeSame(403, 'L\'action de suppression par lot est désactivée.');
        $this->assertNotNull($this->relireOuNull($produit));
    }
}
