<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Factory\BrandFactory;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Admin\DeletionPolicy;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression : la politique comptait toujours 0 (entité passée en paramètre DQL au lieu de l'identifiant `UuidType`),
 * donc ne refusait jamais rien. Les comptages sont testés explicitement, cas refusé comme cas permis.
 */
final class DeletionPolicyTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function politique(): DeletionPolicy
    {
        return self::getContainer()->get(DeletionPolicy::class);
    }

    public function testProduitReferenceParUneLigneDeCommandeEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        OrderFactory::new()->avecLignes([[$produit, 1]])->soumise()->create();

        $raison = $this->politique()->refusalReason($produit, null);

        $this->assertNotNull($raison, 'Un produit commandé ne doit pas être supprimable (le comptage ne doit pas valoir 0).');
        $this->assertStringContainsString('figure dans des commandes', $raison);
    }

    public function testProduitNonCommandeEstSupprimableMemeSiUnAutreProduitEstCommande(): void
    {
        $commande = ProductFactory::createOne(['stock' => 5]);
        $libre = ProductFactory::createOne();
        OrderFactory::new()->avecLignes([[$commande, 1]])->soumise()->create();

        $this->assertNull($this->politique()->refusalReason($libre, null), 'Le comptage doit être limité au produit visé.');
    }

    public function testCategorieContenantDesProduitsEstRefusee(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['category' => $categorie]);

        $raison = $this->politique()->refusalReason($categorie, null);

        $this->assertNotNull($raison);
        $this->assertStringContainsString('contient des produits', $raison);
    }

    public function testCategorieVideEstSupprimableMemeSiUneAutreContientDesProduits(): void
    {
        $vide = CategoryFactory::createOne();
        ProductFactory::createOne();

        $this->assertNull($this->politique()->refusalReason($vide, null));
    }

    public function testMarqueUtiliseeParUnProduitEstRefusee(): void
    {
        $marque = BrandFactory::createOne();
        ProductFactory::createOne(['brand' => $marque]);

        $raison = $this->politique()->refusalReason($marque, null);

        $this->assertNotNull($raison);
        $this->assertStringContainsString('utilisée par des produits', $raison);
    }

    public function testMarqueInutiliseeEstSupprimable(): void
    {
        $inutilisee = BrandFactory::createOne();
        ProductFactory::createOne();

        $this->assertNull($this->politique()->refusalReason($inutilisee, null));
    }

    public function testUtilisateurNePeutPasSeSupprimerMaisPeutSupprimerUnAutre(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $autre = UserFactory::createOne();

        $this->assertNotNull($this->politique()->refusalReason($admin, $admin), 'Auto-suppression interdite.');
        $this->assertNull($this->politique()->refusalReason($autre, $admin));
    }

    public function testEntiteInconnueDeLaPolitiqueEstSupprimable(): void
    {
        $this->assertNull($this->politique()->refusalReason(new \stdClass(), null));
    }
}
