<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Order;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CsrfAssistant;
use App\Tests\Support\TrouveEntites;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lot 5 de l'ADR 0006 : l'email de confirmation de paiement part dans la langue de l'URL de paiement.
 */
final class EmailConfirmationTraduitTest extends WebTestCase
{
    use CsrfAssistant;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;
    use TrouveEntites;

    protected function setUp(): void
    {
        parent::setUp();
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    private function payer(KernelBrowser $client, string $locale, string $id): void
    {
        $client->request('POST', \sprintf('/%s/paiement/%s/succes', $locale, $id), ['_csrf_token' => $this->jetonCsrfValide($client)]);
    }

    /** Commande d'un client connecté, en attente de paiement (1 x 2 produits à 12,50 € TTC). */
    private function commandeClient(KernelBrowser $client): Order
    {
        $proprietaire = UserFactory::createOne(['email' => 'paul@example.com']);
        $produit = ProductFactory::createOne(['name' => 'Hautbois', 'priceInCents' => 1250, 'stock' => 10]);
        $commande = OrderFactory::new()->pour($proprietaire)->avecLignes([[$produit, 2]])->soumise()->create();
        $client->loginUser($proprietaire);

        return $commande;
    }

    /** Commande invitée passée par le vrai checkout (accès de session), retourne l'identifiant. */
    private function commandeInvite(KernelBrowser $client, string $locale): string
    {
        $produit = ProductFactory::createOne(['name' => 'Hautbois', 'priceInCents' => 1250, 'stock' => 10]);
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->call('add');
        $client->catchExceptions(true);
        $client->request('POST', '/'.$locale.'/commander', ['checkout_form' => [
            'recipientName' => 'Jeanne Martin', 'line1' => 'Rue de la Loi 16', 'line2' => '', 'postalCode' => '1000',
            'city' => 'Bruxelles', 'phone' => '+32 2 123 45 67', 'firstName' => 'Jeanne', 'lastName' => 'Martin',
            'email' => 'jeanne@example.com', '_token' => $this->jetonCsrfValide($client),
        ]]);
        $this->assertResponseRedirects();
        $this->assertSame(1, preg_match('#/paiement/([0-9a-f-]{36})#', (string) $client->getResponse()->headers->get('Location'), $m), 'Redirection vers le paiement attendue.');

        return $m[1];
    }

    private function email(): TemplatedEmail
    {
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(TemplatedEmail::class, $email);

        return $email;
    }

    private function assertSansCleBrute(TemplatedEmail $email): void
    {
        foreach ([(string) $email->getTextBody(), (string) $email->getHtmlBody(), (string) $email->getSubject()] as $corps) {
            $this->assertStringNotContainsString('email.confirmation.', $corps, 'Clé de traduction brute dans l\'email.');
            $this->assertStringNotContainsString('email.common.', $corps, 'Clé de traduction brute dans l\'email.');
        }
    }

    public function testInviteEnAnglaisRecoitUnEmailAnglaisAvecLienDeSuiviValide(): void
    {
        $client = static::createClient();
        $id = $this->commandeInvite($client, 'en');

        $this->payer($client, 'en', $id);

        $email = $this->email();
        $this->assertSame('en', $email->getLocale(), 'La locale de l\'email doit être celle de l\'URL.');
        $this->assertEmailSubjectContains($email, 'Confirmation of your order CMD-');
        $this->assertEmailTextBodyContains($email, 'Thank you for your order, Jeanne!');
        $this->assertEmailHtmlBodyContains($email, 'Thank you for your order, Jeanne!');
        $this->assertEmailHtmlBodyContains($email, 'Unit price');
        $this->assertEmailTextBodyContains($email, 'Total (incl. VAT): €');
        $this->assertEmailTextBodyContains($email, '€12.50');
        $this->assertEmailHtmlBodyContains($email, '€12.50');
        $this->assertEmailTextBodyContains($email, 'Delivery to:');
        $this->assertEmailTextBodyContains($email, 'Belgium');
        $this->assertEmailTextBodyContains($email, 'Demo order.');
        foreach (['Confirmation de votre commande', 'Merci pour votre commande', 'Prix unitaire', 'Livraison', 'Belgique', 'Sous-total'] as $francais) {
            $this->assertStringNotContainsString($francais, (string) $email->getTextBody().$email->getHtmlBody().$email->getSubject(), 'Texte français dans un email anglais : '.$francais);
        }
        $this->assertSansCleBrute($email);

        $this->assertSame(1, preg_match('#https?://\S+/en/commande/'.$id.'/suivi\?\S+#', (string) $email->getTextBody(), $m), 'Lien de suivi /en/ signé attendu.');
        $this->assertEmailHtmlBodyContains($email, '/en/commande/'.$id.'/suivi');

        $client->restart();
        $client->request('GET', $m[0]);
        $this->assertResponseIsSuccessful('Le lien de suivi de l\'email doit être valide.');
    }

    public function testInviteEnFrancaisRecoitUnEmailFrancais(): void
    {
        $client = static::createClient();
        $id = $this->commandeInvite($client, 'fr');

        $this->payer($client, 'fr', $id);

        $email = $this->email();
        $this->assertSame('fr', $email->getLocale());
        $this->assertEmailSubjectContains($email, 'Confirmation de votre commande CMD-');
        $this->assertEmailTextBodyContains($email, 'Merci pour votre commande, Jeanne !');
        $this->assertEmailTextBodyContains($email, "12,50\u{00A0}€");
        $this->assertEmailHtmlBodyContains($email, 'Prix unitaire');
        $this->assertEmailTextBodyContains($email, 'Livraison à :');
        $this->assertEmailTextBodyContains($email, 'Belgique');
        $this->assertStringNotContainsString('Unit price', (string) $email->getHtmlBody());
        $this->assertSansCleBrute($email);

        $this->assertSame(1, preg_match('#https?://\S+/fr/commande/'.$id.'/suivi\?\S+#', (string) $email->getTextBody(), $m), 'Lien de suivi /fr/ signé attendu.');
        $client->restart();
        $client->request('GET', $m[0]);
        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('localesProvider')]
    public function testClientConnecteRecoitLaLangueDeLUrlSansLienDeSuivi(string $locale, string $sujet, string $texte): void
    {
        $client = static::createClient();
        $commande = $this->commandeClient($client);

        $this->payer($client, $locale, $commande->getId()->toRfc4122());

        $email = $this->email();
        $this->assertSame($locale, $email->getLocale());
        $this->assertEmailSubjectContains($email, $sujet.' '.$commande->getReference());
        $this->assertEmailTextBodyContains($email, $texte);
        $this->assertStringNotContainsString('/suivi', (string) $email->getTextBody().$email->getHtmlBody(), 'Pas de lien de suivi pour un client connecté.');
        $this->assertSansCleBrute($email);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function localesProvider(): iterable
    {
        yield 'en' => ['en', 'Confirmation of your order', 'Total (incl. VAT): €'];
        yield 'fr' => ['fr', 'Confirmation de votre commande', 'Total TTC'];
    }
}
