<?php

declare(strict_types=1);

namespace App\Tests\Integration\Translation;

use App\Enum\CatalogueSort;
use App\Enum\OrderStatus;
use App\Enum\VatRate;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class EnumsTraductionTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{\BackedEnum&\Symfony\Contracts\Translation\TranslatableInterface, string, string}>
     */
    public static function casProvider(): iterable
    {
        $segments = [
            OrderStatus::class => 'order_status',
            CatalogueSort::class => 'catalogue_sort',
            VatRate::class => 'vat_rate',
        ];
        foreach ($segments as $enum => $segment) {
            foreach ($enum::cases() as $cas) {
                yield (new \ReflectionClass($enum))->getShortName().'::'.$cas->name => [$cas, $cas->label(), 'enum.'.$segment.'.'.(string) $cas->value];
            }
        }
    }

    #[DataProvider('casProvider')]
    public function testTraductionFrancaiseIdentiqueAuLabel(\BackedEnum&\Symfony\Contracts\Translation\TranslatableInterface $cas, string $label, string $cle): void
    {
        $traducteur = static::getContainer()->get(TranslatorInterface::class);

        $this->assertSame($label, $cas->trans($traducteur, 'fr'), 'La traduction fr doit être identique à label() ('.$cle.').');
    }

    #[DataProvider('casProvider')]
    public function testTraductionAnglaiseNonVideEtDistinctDeLaCle(\BackedEnum&\Symfony\Contracts\Translation\TranslatableInterface $cas, string $label, string $cle): void
    {
        $traducteur = static::getContainer()->get(TranslatorInterface::class);

        $traduction = $cas->trans($traducteur, 'en');

        $this->assertNotSame('', $traduction, 'La traduction en ne doit pas être vide.');
        $this->assertNotSame($cle, $traduction, 'La clé '.$cle.' n\'est pas traduite en anglais.');
    }
}
