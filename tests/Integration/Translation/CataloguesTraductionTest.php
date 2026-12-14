<?php

declare(strict_types=1);

namespace App\Tests\Integration\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CataloguesTraductionTest extends KernelTestCase
{
    private const DOSSIER = __DIR__.'/../../../translations';

    /**
     * @return iterable<string, array{string}>
     */
    public static function domainesProvider(): iterable
    {
        foreach (['messages+intl-icu', 'emails+intl-icu', 'validators'] as $domaine) {
            yield $domaine => [$domaine];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function aplatir(string $fichier): array
    {
        if (!is_file($fichier)) {
            return [];
        }

        $donnees = Yaml::parseFile($fichier);
        if (!\is_array($donnees)) {
            return [];
        }

        $plat = [];
        $parcourir = static function (array $noeud, string $prefixe) use (&$plat, &$parcourir): void {
            foreach ($noeud as $cle => $valeur) {
                $chemin = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
                if (\is_array($valeur)) {
                    $parcourir($valeur, $chemin);
                } else {
                    $plat[$chemin] = $valeur;
                }
            }
        };
        $parcourir($donnees, '');

        return $plat;
    }

    #[DataProvider('domainesProvider')]
    public function testLesCataloguesFrEtEnOntLesMemesCles(string $domaine): void
    {
        $fr = array_keys(self::aplatir(self::DOSSIER.'/'.$domaine.'.fr.yaml'));
        $en = array_keys(self::aplatir(self::DOSSIER.'/'.$domaine.'.en.yaml'));

        $this->assertSame([], array_values(array_diff($fr, $en)), 'Clés présentes en fr mais absentes en en (domaine '.$domaine.').');
        $this->assertSame([], array_values(array_diff($en, $fr)), 'Clés présentes en en mais absentes en fr (domaine '.$domaine.').');
    }

    public function testAucuneTraductionAnglaiseVideOuRecopieeDeLaCle(): void
    {
        foreach (['messages+intl-icu', 'emails+intl-icu', 'validators'] as $domaine) {
            foreach (self::aplatir(self::DOSSIER.'/'.$domaine.'.en.yaml') as $cle => $valeur) {
                $this->assertIsString($valeur, 'Valeur non textuelle : '.$domaine.'/'.$cle);
                $this->assertNotSame('', trim($valeur), 'Traduction en vide : '.$domaine.'/'.$cle);
            }
        }
    }

    /**
     * Le domaine « security » n'est surchargé qu'en français : l'anglais est fourni nativement par Symfony.
     */
    public function testDomaineSecurityEstSurchargeEnFrancaisSeulementEtAnglaisNatif(): void
    {
        $this->assertFileDoesNotExist(self::DOSSIER.'/security.en.yaml', 'Si security.en.yaml est ajouté, ajouter « security » à domainesProvider.');

        $traducteur = static::getContainer()->get(TranslatorInterface::class);
        $switcher = static::getContainer()->get(LocaleSwitcher::class);

        foreach (self::aplatir(self::DOSSIER.'/security.fr.yaml') as $cle => $francais) {
            $anglais = $switcher->runWithLocale('en', static fn (): string => $traducteur->trans($cle, ['%minutes%' => 3], 'security'));
            $this->assertNotSame('', $anglais, 'Message security vide en anglais : '.$cle);
            $this->assertStringNotContainsString('Trop de tentatives', $anglais, 'Le message security doit rester anglais en locale en : '.$cle);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fichiersIcuProvider(): iterable
    {
        foreach (glob(self::DOSSIER.'/*+intl-icu.*.yaml') ?: [] as $fichier) {
            yield basename($fichier) => [$fichier];
        }
    }

    #[DataProvider('fichiersIcuProvider')]
    public function testAucunMessageIcuInvalide(string $fichier): void
    {
        $locale = (string) preg_replace('#^.*\.([a-z]{2})\.yaml$#', '$1', $fichier);

        $this->addToAssertionCount(1); // Domaine encore vide : rien à valider.
        foreach (self::aplatir($fichier) as $cle => $valeur) {
            $this->assertIsString($valeur, 'Valeur non textuelle : '.$cle);
            @\MessageFormatter::create($locale, $valeur);
            $valide = \U_ZERO_ERROR === intl_get_error_code(); // `create()` signale un motif invalide par le code d'erreur intl.
            $this->assertTrue($valide, 'Message ICU invalide (apostrophe non doublée ?) : '.basename($fichier).' / '.$cle.' : '.intl_get_error_message());
        }
    }
}
