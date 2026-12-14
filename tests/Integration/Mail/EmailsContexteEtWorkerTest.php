<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mail;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\Admin\AdminOrderTransitioner;
use App\Tests\Support\ParcoursObjets;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Translation\LocaleSwitcher;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Régression M1 : en production le mailer est asynchrone, le message NON RENDU est sérialisé dans la file puis
 * rendu par le worker. On capture ici l'original non rendu (événement `MessageEvent` « queued », émis par
 * `Mailer::send()` avant la mise en file), on le sérialise / désérialise, puis on le rend avec le `BodyRenderer`.
 */
final class EmailsContexteEtWorkerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /** @var list<TemplatedEmail> */
    private array $captures = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->captures = [];
        self::getContainer()->get('event_dispatcher')->addListener(MessageEvent::class, function (MessageEvent $evenement): void {
            $message = $evenement->getMessage();
            if ($evenement->isQueued() && $message instanceof TemplatedEmail) {
                // Copie profonde via sérialisation : l'état au moment de l'envoi, avant tout rendu.
                $this->captures[] = unserialize(serialize($message));
            }
        }, 1000);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /** Rend le message comme le worker : après un aller-retour de sérialisation et un `clear()` de l'EntityManager. */
    private function rendreCommeLeWorker(TemplatedEmail $original, string $locale): TemplatedEmail
    {
        $this->assertFalse($original->isRendered(), 'Pré-condition : message non rendu.');
        $serialise = serialize($original);
        $this->assertSame([], ParcoursObjets::interdites(ParcoursObjets::classesSerialisees($serialise)), 'Le message mis en file ne doit contenir aucune entité ni collection.');

        $this->em()->clear();
        $message = unserialize($serialise);
        $this->assertInstanceOf(TemplatedEmail::class, $message);

        $rendu = self::getContainer()->get(LocaleSwitcher::class)->runWithLocale($locale, static function () use ($message): TemplatedEmail {
            self::getContainer()->get('twig.mime_body_renderer')->render($message);

            return $message;
        });
        $this->assertTrue($rendu->isRendered());

        return $rendu;
    }

    private function unEmail(): TemplatedEmail
    {
        $this->assertCount(1, $this->captures, 'Un seul email doit être mis en file.');

        return $this->captures[0];
    }

    public function testContexteDeLEmailDeConfirmationSansEntite(): void
    {
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();

        $email = $this->unEmail();

        $this->assertSame([], ParcoursObjets::interdites(ParcoursObjets::classes($email->getContext())), 'Contexte de confirmation : aucun objet App\Entity\*.');
    }

    public function testContexteDeLEmailDExpeditionSansEntite(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();
        $this->captures = [];

        self::getContainer()->get(AdminOrderTransitioner::class)->apply($commande->getId(), 'ship');

        $this->assertSame([], ParcoursObjets::interdites(ParcoursObjets::classes($this->unEmail()->getContext())), 'Contexte d\'expédition : aucun objet App\Entity\*.');
    }

    public function testExpeditionRendueCommeLeWorkerSurCommandeSansArticlesInitialises(): void
    {
        $commande = OrderFactory::new()
            ->with(['firstName' => 'Jeanne'])
            ->avecLignes([[ProductFactory::createOne(['name' => 'Hautbois', 'priceInCents' => 123456, 'stock' => 5]), 1]])
            ->payee()->create();
        $reference = $commande->getReference();
        $this->captures = [];
        // La commande est chargée par le transitionneur sans que les articles soient touchés.
        $this->em()->clear();

        self::getContainer()->get(AdminOrderTransitioner::class)->apply($commande->getId(), 'ship');
        $rendu = $this->rendreCommeLeWorker($this->unEmail(), 'fr');

        $html = (string) $rendu->getHtmlBody();
        $texte = (string) $rendu->getTextBody();
        foreach ([$html, $texte] as $corps) {
            $this->assertStringContainsString('Hautbois', $corps, 'Les articles doivent figurer dans l\'email d\'expédition rendu par le worker.');
            $this->assertStringContainsString('Bonne nouvelle, Jeanne', $corps);
            $this->assertStringContainsString('Good news, Jeanne', $corps);
            $this->assertLessThan(strpos($corps, 'Good news'), strpos($corps, 'Bonne nouvelle'), 'Français avant anglais.');
        }
        $this->assertStringContainsString('<strong>'.$reference.'</strong>', $html, 'Référence en gras (HTML).');
        $this->assertStringNotContainsString('%ref%', $html);
    }

    public function testConfirmationEnAnglaisRendueCommeLeWorker(): void
    {
        $commande = OrderFactory::new()
            ->with(['firstName' => 'Jane'])
            ->avecLignes([[ProductFactory::createOne(['name' => 'Oboe', 'priceInCents' => 123456, 'stock' => 5]), 2]])
            ->soumise()->create();
        $this->captures = [];

        // Paiement en anglais : la locale courante pilote la langue de l'email.
        self::getContainer()->get(LocaleSwitcher::class)->runWithLocale('en', static function () use ($commande): void {
            self::getContainer()->get('state_machine.order_process')->apply($commande, 'pay');
        });
        $email = $this->unEmail();
        $this->assertSame('en', $email->getLocale());
        $this->em()->clear();

        $rendu = $this->rendreCommeLeWorker($email, 'en');

        $html = (string) $rendu->getHtmlBody();
        $texte = (string) $rendu->getTextBody();
        $this->assertStringContainsString('Oboe', $html);
        $this->assertStringContainsString('Oboe', $texte);
        $this->assertStringContainsString('<strong>'.$commande->getReference().'</strong>', $html);
        $this->assertStringContainsString('€1,234.56', $html, 'Prix au format anglais.');
        $this->assertStringContainsString('€2,469.12', $texte, 'Total de la ligne au format anglais.');
        $this->assertStringNotContainsString("\u{00A0}€", $html);
    }
}
