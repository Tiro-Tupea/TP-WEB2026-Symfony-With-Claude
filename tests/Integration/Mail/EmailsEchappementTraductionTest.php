<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mail;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Mail\OrderEmailSnapshot;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

/**
 * Correctif F2 : le message traduit (passé par `|raw`) est échappé AVANT l'insertion de la référence en gras.
 * Un catalogue de test remplace la phrase d'introduction par un texte contenant `&` et `<`.
 */
final class EmailsEchappementTraductionTest extends KernelTestCase
{
    /** Locale de test dérivée du message : le cache de catalogues (par locale) ne peut pas servir un message périmé. */
    private string $localeTest = 'xx';

    private function instantane(string $reference): OrderEmailSnapshot
    {
        return OrderEmailSnapshot::fromOrder(new Order($reference, 'jeanne@example.com', 'Jeanne', 'Martin', new Address('Jeanne Martin', 'Rue de la Loi 16', null, '1000', 'Bruxelles', 'BE', null)));
    }

    /**
     * Les catalogues `fr` et `en` sont en cache : une locale de test `xx…` (repli sur `fr`) reçoit le message hostile.
     */
    private function surchargerIntro(string $message): void
    {
        $this->localeTest = 'xx'.substr(md5($message), 0, 8);
        $traducteur = self::getContainer()->get('translator.default');
        $traducteur->setFallbackLocales(['fr']);
        $traducteur->addLoader('array', new ArrayLoader());
        $traducteur->addResource('array', [
            'email.confirmation.intro' => $message,
            'email.shipped.intro' => $message,
        ], $this->localeTest, 'emails+intl-icu');
    }

    /**
     * @param \Closure(Environment): string $rendu
     */
    private function rendre(\Closure $rendu): string
    {
        $twig = self::getContainer()->get(Environment::class);

        return self::getContainer()->get(LocaleSwitcher::class)->runWithLocale($this->localeTest, static fn (): string => $rendu($twig));
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    private function cas(string $reference): array
    {
        $commande = $this->instantane($reference);

        return [
            'confirmation' => ['emails/order_confirmation.html.twig', ['order' => $commande, 'trackingUrl' => null]],
            'expedition' => ['emails/_order_shipped_part.html.twig', ['order' => $commande, 'locale' => $this->localeTest, 'trackingUrl' => null]],
        ];
    }

    public function testMessageTraduitContenantEsperluetteEtChevronEstEchappe(): void
    {
        self::bootKernel();
        $this->surchargerIntro('Flûtes & <i>anches</i> : commande {reference} <script>alert(1)</script>');

        foreach ($this->cas('CMD-1') as $nom => [$gabarit, $contexte]) {
            $html = $this->rendre(static fn (Environment $twig): string => $twig->render($gabarit, $contexte));
            $this->assertStringContainsString('Flûtes &amp; &lt;i&gt;anches&lt;/i&gt; : commande <strong>CMD-1</strong> &lt;script&gt;alert(1)&lt;/script&gt;', $html, 'Message échappé, référence en gras : '.$nom);
            $this->assertStringNotContainsString('<script>', $html, $nom);
            $this->assertStringNotContainsString('<i>anches', $html, $nom);
        }
    }

    public function testReferenceOrdinaireNEstPasDoublementEchappee(): void
    {
        self::bootKernel();
        $this->localeTest = 'fr';
        $twig = self::getContainer()->get(Environment::class);

        foreach ($this->cas('CMD-20261214-ABCDEF') as $nom => [$gabarit, $contexte]) {
            $html = $twig->render($gabarit, $contexte);
            $this->assertStringContainsString('<strong>CMD-20261214-ABCDEF</strong>', $html, $nom);
            $this->assertStringNotContainsString('&amp;amp;', $html, 'Double échappement : '.$nom);
            $this->assertStringNotContainsString('&amp;lt;', $html, $nom);
            $this->assertStringNotContainsString('%ref%', $html, 'Marqueur de remplacement résiduel : '.$nom);
        }
    }

    public function testReferenceAvecEsperluetteEchappeeUneSeuleFois(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get(Environment::class);

        $html = $twig->render('emails/order_confirmation.html.twig', ['order' => $this->instantane('A&B'), 'trackingUrl' => null]);

        $this->assertStringContainsString('<strong>A&amp;B</strong>', $html);
        $this->assertStringNotContainsString('A&amp;amp;B', $html);
    }

    public function testVersionTexteNEstPasEchappee(): void
    {
        self::bootKernel();
        $this->surchargerIntro('Flûtes & <anches> : commande {reference}');
        $commande = $this->instantane('A&B');

        $confirmation = $this->rendre(static fn (Environment $twig): string => $twig->render('emails/order_confirmation.txt.twig', ['order' => $commande, 'trackingUrl' => null]));
        $expedition = $this->rendre(fn (Environment $twig): string => $twig->render('emails/_order_shipped_part.txt.twig', ['order' => $commande, 'locale' => $this->localeTest, 'trackingUrl' => null]));

        foreach ([$confirmation, $expedition] as $texte) {
            $this->assertStringContainsString('Flûtes & <anches> : commande A&B', $texte, 'Le texte brut ne doit pas être échappé en HTML.');
            $this->assertStringNotContainsString('&amp;', $texte);
            $this->assertStringNotContainsString('<strong>', $texte);
        }
    }
}
