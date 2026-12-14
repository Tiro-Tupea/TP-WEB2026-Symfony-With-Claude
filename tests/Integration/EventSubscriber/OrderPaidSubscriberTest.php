<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderPaidSubscriberTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function email(): TemplatedEmail
    {
        $messages = self::getMailerMessages();
        $this->assertCount(1, $messages, 'Un seul email doit être envoyé.');

        $this->assertInstanceOf(TemplatedEmail::class, $messages[0]);

        return $messages[0];
    }

    public function testEmailInviteContientDestinataireSujetEtLienDeSuiviSigne(): void
    {
        $commande = OrderFactory::new()
            ->with(['email' => 'jeanne@example.com', 'firstName' => 'Jeanne', 'lastName' => 'Martin'])
            ->avecLignes([[ProductFactory::createOne(['name' => 'Hautbois', 'stock' => 5]), 1]])
            ->payee()->create();

        $email = $this->email();

        $this->assertEmailAddressContains($email, 'to', 'jeanne@example.com');
        $this->assertEmailSubjectContains($email, 'Confirmation de votre commande '.$commande->getReference());
        $this->assertEmailTextBodyContains($email, 'Hautbois');
        $this->assertEmailTextBodyContains($email, '/fr/commande/'.$commande->getId()->toRfc4122().'/suivi');
        $this->assertEmailTextBodyContains($email, '_hash=');
        $this->assertEmailHtmlBodyContains($email, '/suivi');
        $this->assertEmailTextBodyContains($email, 'valable 7 jours');
        $this->assertEmailTextBodyContains($email, 'Commande de démonstration');
        $this->assertEmailHtmlBodyContains($email, 'Commande de démonstration');
        $this->assertStringNotContainsString('30 jours', (string) $email->getTextBody());
    }

    public function testEmailClientConnecteNeContientPasDeLienDeSuivi(): void
    {
        $client = UserFactory::createOne(['email' => 'paul@example.com']);
        OrderFactory::new()->pour($client)
            ->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])
            ->payee()->create();

        $email = $this->email();

        $this->assertEmailAddressContains($email, 'to', 'paul@example.com');
        $this->assertStringNotContainsString('/suivi', (string) $email->getTextBody(), 'Pas de lien de suivi pour un client connecté.');
        $this->assertStringNotContainsString('/suivi', (string) $email->getHtmlBody());
    }

    public function testPaiementHorsRequeteEnvoieUnEmailFrancais(): void
    {
        $client = UserFactory::createOne(['email' => 'paul@example.com']);
        OrderFactory::new()->pour($client)
            ->avecLignes([[ProductFactory::createOne(['name' => 'Hautbois', 'priceInCents' => 1250, 'stock' => 5]), 1]])
            ->payee()->create();

        $email = $this->email();

        $this->assertSame('fr', $email->getLocale(), 'Sans requête (CLI, fixtures), l\'email est en français.');
        $this->assertEmailSubjectContains($email, 'Confirmation de votre commande');
        $this->assertEmailTextBodyContains($email, 'Merci pour votre commande');
        $this->assertEmailTextBodyContains($email, "12,50\u{00A0}€");
        $this->assertStringNotContainsString('email.confirmation.', (string) $email->getTextBody().$email->getHtmlBody());
    }

    public function testEmailInviteHorsRequeteContientUnLienDeSuiviFrancais(): void
    {
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();

        $this->assertEmailTextBodyContains($this->email(), '/fr/commande/');
    }

    public function testDonneesUtilisateurEchappeesDansLesDeuxCorpsDeLEmail(): void
    {
        $nom = '<script>alert(1)</script>';
        OrderFactory::new()
            ->with(['firstName' => 'Jeanne', 'lastName' => $nom])
            ->avecLignes([[ProductFactory::createOne(['name' => '<img src=x onerror=alert(1)>', 'stock' => 5]), 1]])
            ->payee()->create();

        $html = (string) $this->email()->getHtmlBody();

        $this->assertStringNotContainsString('<script>', $html, 'Le nom du client doit être échappé.');
        $this->assertStringNotContainsString('<img src=x', $html, 'Le nom du produit doit être échappé.');
        $this->assertStringContainsString('&lt;img src=x', $html);
    }
}
