<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mail;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Mail\OrderEmailSnapshot;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * La phrase d'introduction des emails passe par `|raw` (pour mettre la référence en gras) : la référence,
 * seule donnée insérée, doit y être échappée. Rendu direct des gabarits avec une référence hostile.
 */
final class EmailsReferenceEchappeeTest extends KernelTestCase
{
    private const HOSTILE = 'CMD-<img src=x onerror=alert(1)>&"';

    private function commande(): Order
    {
        return new Order(self::HOSTILE, 'jeanne@example.com', 'Jeanne', 'Martin', new Address('Jeanne Martin', 'Rue de la Loi 16', null, '1000', 'Bruxelles', 'BE', null));
    }

    /** @return list<array{string, array<string, mixed>}> */
    private function cas(): array
    {
        $commande = OrderEmailSnapshot::fromOrder($this->commande());

        return [
            ['emails/order_confirmation.html.twig', ['order' => $commande, 'trackingUrl' => null]],
            ['emails/order_shipped.html.twig', ['order' => $commande, 'trackingUrlFr' => null, 'trackingUrlEn' => null]],
        ];
    }

    public function testReferenceHostileEchappeeDansLesEmailsHtml(): void
    {
        $twig = static::getContainer()->get(Environment::class);

        foreach ($this->cas() as [$gabarit, $contexte]) {
            $html = $twig->render($gabarit, $contexte);
            $this->assertStringNotContainsString('<img src=x', $html, 'Référence non échappée dans '.$gabarit);
            $this->assertStringContainsString('<strong>CMD-&lt;img src=x onerror=alert(1)&gt;&amp;&quot;</strong>', $html, 'Référence attendue échappée et en gras dans '.$gabarit);
        }
    }
}
