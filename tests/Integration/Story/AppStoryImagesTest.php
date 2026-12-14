<?php

declare(strict_types=1);

namespace App\Tests\Integration\Story;

use App\Entity\Product;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AppStoryImagesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testChaqueImageDesProduitsDeDemoExisteSurLeDisque(): void
    {
        self::bootKernel();
        AppStory::load();

        $produits = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Product::class)->findAll();
        $this->assertNotEmpty($produits);

        $racine = self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/';
        foreach ($produits as $produit) {
            $fichier = $produit->getImageFilename();
            $this->assertNotNull($fichier, \sprintf('« %s » doit avoir une image.', $produit->getName()));
            $this->assertFileExists($racine.$fichier, \sprintf('Image manquante pour « %s » : %s', $produit->getName(), $fichier));
        }
    }
}
