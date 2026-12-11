<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Enum\VatRate;
use App\Pricing\Vat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VatTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function casExtraction(): iterable
    {
        yield '21 % : 19,99 EUR' => [1999, 2100, 347];
        yield '21 % : montant exact' => [121, 2100, 21];
        yield '21 % : port forfaitaire' => [990, 2100, 172];
        yield '21 % : 3 centimes' => [3, 2100, 1];
        yield '21 % : 2 centimes' => [2, 2100, 0];
        yield '12 % : demi exact arrondi au supérieur' => [14, 1200, 2];
        yield '12 % : 112 centimes exacts' => [112, 1200, 12];
        yield '6 % : 19,99 EUR' => [1999, 600, 113];
        yield '6 % : 106 centimes exacts' => [106, 600, 6];
        yield '0 % : toujours zéro' => [1999, 0, 0];
        yield 'montant nul' => [0, 2100, 0];
        yield 'montant maximal d\'un produit (100 000 EUR)' => [10_000_000, 2100, 1_735_537];
    }

    #[DataProvider('casExtraction')]
    public function testExtractionDeLaTvaContenueDansLeTtc(int $ttc, int $taux, int $attendu): void
    {
        $this->assertSame($attendu, Vat::extractFromGross($ttc, $taux), \sprintf('TVA de %d centimes TTC à %d points de base.', $ttc, $taux));
    }

    public function testLesTauxBelgesDeLEnumSontAcceptes(): void
    {
        // @phpstan-ignore method.alreadyNarrowedType (épingle les taux belges de l'énumération)
        $this->assertSame([2100, 1200, 600, 0], array_map(static fn (VatRate $t): int => $t->value, VatRate::cases()));
        foreach (VatRate::cases() as $taux) {
            $tva = Vat::extractFromGross(10_000, $taux->value);
            $this->assertLessThanOrEqual(10_000, $tva, 'La TVA ne peut pas dépasser le TTC.');
        }
    }

    public function testLaTvaNeDepasseJamaisLeTtcAuTauxMaximal(): void
    {
        $this->assertSame(5_000, Vat::extractFromGross(10_000, 10_000), 'À 100 %, la moitié du TTC est de la TVA.');
    }

    public function testLeResultatEstToujoursUnEntier(): void
    {
        // @phpstan-ignore method.alreadyNarrowedType (garde-fou de non-régression : les montants restent des entiers)
        $this->assertIsInt(Vat::extractFromGross(1999, 2100));
    }

    public function testMontantNegatifEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Vat::extractFromGross(-1, 2100);
    }

    public function testTauxNegatifEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Vat::extractFromGross(100, -1);
    }

    public function testTauxSuperieurAuMaximumEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Vat::extractFromGross(100, 10_001);
    }

    public function testLeConstructeurEstPrive(): void
    {
        $this->assertTrue((new \ReflectionClass(Vat::class))->getConstructor()?->isPrivate(), 'Vat est une classe utilitaire non instanciable.');
    }
}
