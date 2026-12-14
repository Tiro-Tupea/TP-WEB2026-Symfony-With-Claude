<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lot 5 de l'ADR 0006 : l'email d'expédition (déclenché depuis /admin, langue du client inconnue) est bilingue,
 * partie française puis partie anglaise.
 */
final class EmailExpeditionBilingueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function expedier(KernelBrowser $client, Order $commande): Email
    {
        $client->loginUser(UserFactory::new()->admin()->create());
        $id = $commande->getId()->toRfc4122();
        $crawler = $client->request('GET', '/admin/order/'.$id);
        $jeton = (string) $crawler->filter('form[action*="/transition/"] input[name="_token"]')->first()->attr('value');
        $client->request('POST', \sprintf('/admin/order/%s/transition/ship', $id), ['_token' => $jeton]);

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function commandeInvite(): Order
    {
        return OrderFactory::new()
            ->with(['email' => 'jeanne@example.com', 'firstName' => 'Jeanne'])
            ->avecLignes([[ProductFactory::createOne(['name' => 'Hautbois', 'priceInCents' => 1250, 'stock' => 5]), 1]])
            ->payee()->create();
    }

    private function assertOrdre(string $corps, string $premier, string $second, string $message): void
    {
        $a = strpos($corps, $premier);
        $b = strpos($corps, $second);
        $this->assertNotFalse($a, 'Absent : '.$premier);
        $this->assertNotFalse($b, 'Absent : '.$second);
        $this->assertLessThan($b, $a, $message);
    }

    public function testSujetEtCorpsContiennentLesDeuxLanguesDansLOrdreFrancaisPuisAnglais(): void
    {
        $client = static::createClient();
        $commande = $this->commandeInvite();
        $ref = $commande->getReference();

        $email = $this->expedier($client, $commande);

        $this->assertEmailSubjectContains($email, \sprintf('Votre commande %s a été expédiée / Your order %s has been shipped', $ref, $ref));
        $texte = (string) $email->getTextBody();
        $html = (string) $email->getHtmlBody();
        $this->assertOrdre($texte, 'Bonne nouvelle, Jeanne', 'Good news, Jeanne', 'Texte : français avant anglais.');
        $this->assertOrdre($texte, 'Livraison à :', 'Delivery to:', 'Texte : adresse fr avant en.');
        $this->assertOrdre($html, 'Bonne nouvelle, Jeanne', 'Good news, Jeanne', 'HTML : français avant anglais.');
        $this->assertOrdre($html, 'lang="fr"', 'lang="en"', 'HTML : blocs lang fr puis en.');
        $this->assertStringContainsString('<hr>', $html);
        $this->assertStringContainsString('----------------------------------------', $texte, 'Séparateur texte attendu.');
        $this->assertOrdre($texte, 'Belgique', 'Belgium', 'Pays : fr puis en.');
        $this->assertSame(1, substr_count($texte, 'Bonne nouvelle'));
        $this->assertSame(1, substr_count($texte, 'Good news'));
        foreach ([$texte, $html, (string) $email->getSubject()] as $corps) {
            $this->assertStringNotContainsString('email.shipped.', $corps, 'Clé brute.');
            $this->assertStringNotContainsString('email.common.', $corps, 'Clé brute.');
        }
    }

    public function testLiensDeSuiviInviteFrEtEnAvecMemeExpirationEtTousDeuxValides(): void
    {
        $client = static::createClient();
        $commande = $this->commandeInvite();
        $id = $commande->getId()->toRfc4122();

        $email = $this->expedier($client, $commande);

        $texte = (string) $email->getTextBody();
        $this->assertSame(1, preg_match('#https?://\S+/fr/commande/'.$id.'/suivi\?\S+#', $texte, $fr), 'Lien /fr/ attendu.');
        $this->assertSame(1, preg_match('#https?://\S+/en/commande/'.$id.'/suivi\?\S+#', $texte, $en), 'Lien /en/ attendu.');
        $this->assertOrdre($texte, '/fr/commande/', '/en/commande/', 'Lien fr dans la partie fr, lien en dans la partie en.');
        $this->assertOrdre($texte, 'Suivre votre commande', 'Track your order', 'Libellés de suivi fr puis en.');
        $this->assertSame(1, substr_count($texte, '/fr/commande/'));
        $this->assertSame(1, substr_count($texte, '/en/commande/'));

        parse_str((string) parse_url($fr[0], \PHP_URL_QUERY), $queryFr);
        parse_str((string) parse_url($en[0], \PHP_URL_QUERY), $queryEn);
        $this->assertNotEmpty($queryFr['_expiration'] ?? null);
        $this->assertSame($queryFr['_expiration'], $queryEn['_expiration'] ?? null, 'Les deux liens partagent la même expiration.');

        $html = html_entity_decode((string) $email->getHtmlBody());
        $this->assertStringContainsString($fr[0], $html);
        $this->assertStringContainsString($en[0], $html);

        foreach ([$fr[0], $en[0]] as $lien) {
            $client->restart();
            $client->request('GET', $lien);
            $this->assertResponseIsSuccessful('Lien de suivi invalide : '.$lien);
        }
    }

    public function testClientConnecteNeRecoitAucunLienDeSuivi(): void
    {
        $client = static::createClient();
        $acheteur = UserFactory::createOne(['email' => 'paul@example.com']);
        $commande = OrderFactory::new()->pour($acheteur)->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();

        $email = $this->expedier($client, $commande);

        $this->assertStringNotContainsString('/suivi', (string) $email->getTextBody().$email->getHtmlBody());
        $this->assertStringContainsString('lang="en"', (string) $email->getHtmlBody());
    }

    public function testDonneesUtilisateurEchappeesDansLEmailHtmlBilingue(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()
            ->with(['email' => 'x@example.com', 'firstName' => '<b>Jeanne</b>', 'lastName' => 'Martin'])
            ->avecLignes([[ProductFactory::createOne(['name' => '<script>x</script>', 'stock' => 5]), 1]])
            ->payee()->create();

        $html = (string) $this->expedier($client, $commande)->getHtmlBody();

        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringNotContainsString('<b>Jeanne', $html);
    }
}
