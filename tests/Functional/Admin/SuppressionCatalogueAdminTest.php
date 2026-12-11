<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Brand;
use App\Entity\Category;
use App\Factory\BrandFactory;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Suppression des catégories et marques : refusée (message flash) tant qu'elles sont utilisées, permise sinon.
 */
final class SuppressionCatalogueAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function connecterAdmin(KernelBrowser $client): void
    {
        $client->loginUser(UserFactory::new()->admin()->create());
    }

    private function supprimer(KernelBrowser $client, string $crud, string $id): void
    {
        $crawler = $client->request('GET', \sprintf('/admin/%s/%s', $crud, $id));
        $this->assertResponseIsSuccessful();
        $client->request('POST', \sprintf('/admin/%s/%s/delete', $crud, $id), ['token' => $crawler->filter('input[name="token"]')->attr('value')]);
    }

    /**
     * @param class-string<Brand|Category> $classe
     */
    private function existe(string $classe, Brand|Category $entite): bool
    {
        $this->em()->clear();

        return null !== $this->em()->find($classe, $entite->getId());
    }

    public function testCategorieContenantDesProduitsEstRefuseeAvecUnMessage(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie]);

        $this->supprimer($client, 'category', $categorie->getId()->toRfc4122());

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertAnySelectorTextContains('[class*="danger"]', 'contient des produits');
        $this->assertTrue($this->existe(Category::class, $categorie), 'La catégorie utilisée doit subsister.');
    }

    public function testCategorieInutiliseeEstSupprimee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne();

        $this->supprimer($client, 'category', $categorie->getId()->toRfc4122());

        $this->assertResponseRedirects();
        $this->assertFalse($this->existe(Category::class, $categorie), 'La catégorie vide doit être supprimée.');
    }

    public function testMarqueUtiliseeEstRefuseeAvecUnMessage(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $marque = BrandFactory::createOne();
        ProductFactory::createOne(['brand' => $marque]);

        $this->supprimer($client, 'brand', $marque->getId()->toRfc4122());

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertAnySelectorTextContains('[class*="danger"]', 'utilisée par des produits');
        $this->assertTrue($this->existe(Brand::class, $marque), 'La marque utilisée doit subsister.');
    }

    public function testMarqueInutiliseeEstSupprimee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $marque = BrandFactory::createOne();

        $this->supprimer($client, 'brand', $marque->getId()->toRfc4122());

        $this->assertResponseRedirects();
        $this->assertFalse($this->existe(Brand::class, $marque));
    }

    /** @return iterable<string, array{0: string}> */
    public static function crudsSansSuppressionParLot(): iterable
    {
        foreach (['brand', 'category', 'order', 'product', 'user'] as $crud) {
            yield $crud => [$crud];
        }
    }

    #[DataProvider('crudsSansSuppressionParLot')]
    public function testSuppressionParLotEstIndisponiblePourChaqueCrud(string $crud): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);

        $client->request('POST', '/admin/'.$crud.'/batch-delete', ['batchActionName' => 'batchDelete', 'batchActionEntityIds' => []]);

        $this->assertContains($client->getResponse()->getStatusCode(), [400, 403], 'La suppression par lot ne doit pas être servie pour '.$crud.'.');
        $this->assertFalse($client->getResponse()->isRedirection(), 'Aucune suppression ne doit aboutir.');
    }
}
