<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderPaidSubscriberTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function email(): Email
    {
        $messages = self::getMailerMessages();
        $this->assertCount(1, $messages, 'Un seul email doit être envoyé.');

        $this->assertInstanceOf(Email::class, $messages[0]);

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
        $this->assertEmailTextBodyContains($email, '/commande/'.$commande->getId()->toRfc4122().'/suivi');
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
}
