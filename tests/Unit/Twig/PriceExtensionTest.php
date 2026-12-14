<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\LocaleSwitcher;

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

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function montantsAnglaisProvider(): iterable
    {
        yield 'zéro' => [0, '€0.00'];
        yield 'centimes à un chiffre' => [5, '€0.05'];
        yield 'montant courant' => [1999, '€19.99'];
        yield 'milliers' => [123456, '€1,234.56'];
        yield 'millions' => [123456789, '€1,234,567.89'];
        yield 'centaines exactes' => [99900, '€999.00'];
        yield 'négatif' => [-1999, '-€19.99'];
        yield 'négatif avec milliers' => [-123456, '-€1,234.56'];
    }

    #[DataProvider('montantsAnglaisProvider')]
    public function testFormateLePrixEnAnglais(int $centimes, string $attendu): void
    {
        $this->assertSame($attendu, (new PriceExtension())->formatPrice($centimes, 'en'), 'Le format anglais doit être « €1,234.56 ».');
    }

    public function testLocaleRegionaleAnglaiseReconnue(): void
    {
        $this->assertSame('€1,234.56', (new PriceExtension())->formatPrice(123456, 'en_GB'), 'en_GB doit être traitée comme l\'anglais.');
    }

    public function testLeFrancaisResteInchangeAvecLocaleExplicite(): void
    {
        $this->assertSame("1\u{202F}234,56\u{00A0}€", (new PriceExtension())->formatPrice(123456, 'fr'));
        $this->assertSame("1\u{202F}234,56\u{00A0}€", (new PriceExtension())->formatPrice(123456, 'fr_BE'));
    }

    public function testLeParametreLocaleExplicitePrimeSurLeLocaleSwitcher(): void
    {
        $switcher = new LocaleSwitcher('en', []);
        $extension = new PriceExtension($switcher);

        $this->assertSame('€19.99', $extension->formatPrice(1999), 'Sans paramètre, la locale du LocaleSwitcher s\'applique.');
        $this->assertSame("19,99\u{00A0}€", $extension->formatPrice(1999, 'fr'), 'Le paramètre explicite doit primer.');
    }

    public function testRepliFrancaisSansLocaleSwitcher(): void
    {
        $this->assertSame("19,99\u{00A0}€", (new PriceExtension())->formatPrice(1999));
    }

    public function testLaSignatureAccepteUniquementUnEntier(): void
    {
        $parametre = (new \ReflectionMethod(PriceExtension::class, 'formatPrice'))->getParameters()[0];

        $this->assertSame('int', (string) $parametre->getType(), 'Aucun float ne doit être accepté.');
    }
}
