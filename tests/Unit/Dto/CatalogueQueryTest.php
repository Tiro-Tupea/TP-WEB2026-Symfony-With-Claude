<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CatalogueQuery;
use App\Enum\CatalogueSort;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CatalogueQueryTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function termesProvider(): iterable
    {
        yield 'absent' => [null, null];
        yield 'chaîne vide' => ['', null];
        yield 'espaces seuls' => ["   \t  ", null];
        yield 'terme simple' => ['flute', 'flute'];
        yield 'espaces autour' => ['  flute  ', 'flute'];
        yield 'espaces multiples' => ["jupiter   \t  flute", 'jupiter flute'];
        yield 'accents conservés' => ['  flûte ', 'flûte'];
    }

    #[DataProvider('termesProvider')]
    public function testSearchTermNettoieLeTerme(?string $q, ?string $attendu): void
    {
        $this->assertSame($attendu, (new CatalogueQuery(q: $q))->searchTerm());
    }

    public function testTriParDefautEstLeNom(): void
    {
        $this->assertSame(CatalogueSort::Name, (new CatalogueQuery())->tri, 'Le tri par défaut est le nom.');
    }

    public function testLibellesDeTriEnFrancais(): void
    {
        $this->assertSame('Nom (A à Z)', CatalogueSort::Name->label());
        $this->assertSame('Prix croissant', CatalogueSort::PriceAsc->label());
        $this->assertSame('Prix décroissant', CatalogueSort::PriceDesc->label());
        $this->assertSame('Nouveautés', CatalogueSort::Newest->label());
    }

    #[DataProvider('valeursProvider')]
    public function testValeursDeTriDuContratEtValeurInconnue(string $valeur, ?CatalogueSort $attendu): void
    {
        $this->assertSame($attendu, CatalogueSort::tryFrom($valeur));
    }

    /**
     * @return iterable<string, array{string, ?CatalogueSort}>
     */
    public static function valeursProvider(): iterable
    {
        yield 'nom' => ['nom', CatalogueSort::Name];
        yield 'prix croissant' => ['prix-croissant', CatalogueSort::PriceAsc];
        yield 'prix décroissant' => ['prix-decroissant', CatalogueSort::PriceDesc];
        yield 'nouveautés' => ['nouveautes', CatalogueSort::Newest];
        yield 'inconnue' => ['inconnu', null];
    }
}
