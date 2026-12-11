<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression B2 (audit étape 11) : jetons CSRF de session sur les formulaires du back-office.
 */
final class CorrectifsAuditEtape11Test extends WebTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    public function testLeFormulaireDEditionPorteUnJetonDeSessionEtRefuseUnJetonInvalide(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['name' => 'Ancien nom', 'stock' => 5]);

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/edit');
        $this->assertResponseIsSuccessful();
        $jeton = $crawler->filter('input[name="Product[_token]"]')->attr('value');
        $this->assertNotEmpty($jeton);
        // Jeton de session (aléatoire en base64url, long) : un jeton sans état aurait la forme « submit-… » côté cookie.
        $this->assertSame(0, $client->getCookieJar()->get('csrf-token_'.$jeton) ? 1 : 0, 'Aucun cookie de jeton sans état attendu.');

        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Nom piraté';
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product']['_token'] = 'jeton-invalide';
        $client->request('POST', '/admin/product/'.$produit->getId()->toRfc4122().'/edit', $valeurs);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $this->assertSame('Ancien nom', $this->trouver(Product::class, $produit->getId())->getName(), 'Un jeton invalide ne doit rien modifier.');
    }

    public function testLeFormulaireDeStockPorteUnJetonDeSession(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['stock' => 5]);

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/stock');
        $this->assertResponseIsSuccessful();
        $jeton = $crawler->filter('input[name$="[_token]"]')->attr('value');
        $this->assertNotEmpty($jeton);
        $this->assertNull($client->getCookieJar()->get('csrf-token_'.$jeton), 'Pas de cookie de jeton sans état.');

        $formulaire = $crawler->selectButton('Appliquer')->form();
        $valeurs = $formulaire->getPhpValues();
        $nom = array_key_first($valeurs);
        $valeurs[$nom]['delta'] = '3';
        $valeurs[$nom]['_token'] = 'invalide';
        $client->request('POST', '/admin/product/'.$produit->getId()->toRfc4122().'/stock', $valeurs);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $this->assertSame(5, $this->trouver(Product::class, $produit->getId())->getStock());
    }
}
