<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Service\ShippingCostCalculator;
use PHPUnit\Framework\TestCase;

final class ShippingCostCalculatorTest extends TestCase
{
    private function calculateur(?int $seuil = 30000): ShippingCostCalculator
    {
        return new ShippingCostCalculator(990, $seuil, 2100);
    }

    public function testSousLeSeuilLeForfaitEstAppliqueEtLeRestePourLaGratuiteEstCalcule(): void
    {
        $devis = $this->calculateur()->quote(29999);

        $this->assertSame(990, $devis->feeInCents);
        $this->assertFalse($devis->isFree);
        $this->assertSame(1, $devis->remainingForFreeShippingInCents, 'Il manque exactement 1 centime pour atteindre le seuil.');
        $this->assertSame(2100, $devis->vatRateBasisPoints);
    }

    public function testAuSeuilExactLePortEstOffert(): void
    {
        $devis = $this->calculateur()->quote(30000);

        $this->assertSame(0, $devis->feeInCents, 'Le seuil est inclus : le port est offert à 30000.');
        $this->assertTrue($devis->isFree);
        $this->assertNull($devis->remainingForFreeShippingInCents);
    }

    public function testAuDessusDuSeuilLePortEstOffert(): void
    {
        $devis = $this->calculateur()->quote(123456);

        $this->assertSame(0, $devis->feeInCents);
        $this->assertTrue($devis->isFree);
    }

    public function testSousTotalNulAppliqueLeForfait(): void
    {
        $devis = $this->calculateur()->quote(0);

        $this->assertSame(990, $devis->feeInCents);
        $this->assertSame(30000, $devis->remainingForFreeShippingInCents);
    }

    public function testSansSeuilLeForfaitEstToujoursAppliqueSansReste(): void
    {
        $devis = $this->calculateur(null)->quote(10_000_000);

        $this->assertSame(990, $devis->feeInCents);
        $this->assertFalse($devis->isFree);
        $this->assertNull($devis->remainingForFreeShippingInCents, 'Sans seuil, aucun reste à afficher.');
    }

    public function testSousTotalNegatifLeveUneException(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->calculateur()->quote(-1);
    }

    /**
     * @return iterable<string, array{0: int, 1: ?int, 2: int}>
     */
    public static function parametresInvalides(): iterable
    {
        yield 'forfait négatif' => [-1, 30000, 2100];
        yield 'seuil négatif' => [990, -1, 2100];
        yield 'taux négatif' => [990, 30000, -1];
        yield 'taux supérieur à 100 %' => [990, 30000, 10001];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('parametresInvalides')]
    public function testParametresInvalidesSontRefuses(int $forfait, ?int $seuil, int $taux): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ShippingCostCalculator($forfait, $seuil, $taux);
    }

    public function testApplyToFigeLePortEtSaTvaSurLaCommande(): void
    {
        $commande = new Order('CMD-20261211-ABCDEF', 'a@example.com', 'Jean', 'Dupont', new Address('Jean Dupont', 'Rue 1', null, '1000', 'Bruxelles', 'BE', null));

        $this->calculateur()->applyTo($commande);

        $this->assertSame(990, $commande->getShippingInCents());
        $this->assertSame(2100, $commande->getShippingVatRateBasisPoints());
        $this->assertSame(172, $commande->getShippingTaxInCents(), 'TVA extraite de 990 TTC à 21 % : 172 centimes.');
        $this->assertSame(990, $commande->getTotalInCents());
    }
}
