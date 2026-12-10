<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function montantsProvider(): iterable
    {
        yield 'zéro' => [0, "0,00\u{00A0}€"];
        yield 'cinq centimes' => [5, "0,05\u{00A0}€"];
        yield 'montant courant' => [1999, "19,99\u{00A0}€"];
        yield 'milliers (espace fine insécable)' => [123456, "1\u{202F}234,56\u{00A0}€"];
        yield 'millions' => [123456789, "1\u{202F}234\u{202F}567,89\u{00A0}€"];
        yield 'centaines exactes sans séparateur' => [99900, "999,00\u{00A0}€"];
        yield 'négatif' => [-1999, "-19,99\u{00A0}€"];
    }

    #[DataProvider('montantsProvider')]
    public function testFormatePrixEnCentimesSansFloat(int $centimes, string $attendu): void
    {
        $this->assertSame($attendu, (new PriceExtension())->formatPrice($centimes), 'Le montant en centimes doit être formaté exactement.');
    }

    public function testLaSignatureAccepteUniquementUnEntier(): void
    {
        $parametre = (new \ReflectionMethod(PriceExtension::class, 'formatPrice'))->getParameters()[0];

        $this->assertSame('int', (string) $parametre->getType(), 'Aucun float ne doit être accepté.');
    }
}
