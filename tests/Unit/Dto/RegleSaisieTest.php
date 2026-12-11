<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CheckoutData;
use App\Dto\RegistrationData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Audit étape 12, M2 : pas de contenu libre (liens, emails, balises) dans les champs recopiés dans les emails. */
final class RegleSaisieTest extends TestCase
{
    private function validateur(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    private function commande(string $line1 = 'Rue de la Loi 16', ?string $line2 = null, string $city = 'Bruxelles'): CheckoutData
    {
        return new CheckoutData('a@example.com', 'Jean', 'Dupont', 'Jean Dupont', $line1, $line2, '1000', $city, null);
    }

    /** @return iterable<string, array{string}> */
    public static function adressesRefusees(): iterable
    {
        yield 'lien https' => ['Rue de la Loi 16 https://evil.example/paiement'];
        yield 'schéma seul' => ['Visitez http://evil.example'];
        yield 'www' => ['Payez sur www.evil.example'];
        yield 'WWW majuscules' => ['WWW.EVIL.EXAMPLE'];
        yield 'domaine nu' => ['evil.example'];
        yield 'email' => ['contact@evil.example'];
        yield 'balise' => ['<a href="x">Cliquez</a>'];
        yield 'chevron' => ['Rue > Autre'];
        yield 'retour ligne' => ["Rue 1\nPayez ici"];
    }

    /** @return iterable<string, array{string}> */
    public static function adressesBelgesAcceptees(): iterable
    {
        yield 'simple' => ['Rue de la Loi 16'];
        yield 'numéro avec lettre' => ['Avenue Louise 12A'];
        yield 'boîte' => ['Rue Neuve 25 bte 3'];
        yield 'boîte avec barre' => ['Chaussée de Waterloo 1050/3'];
        yield 'accents' => ['Rue de l\'Étuve 7, étage 2'];
        yield 'apostrophe typographique' => ['Place de l’Albertine 2'];
        yield 'abréviation' => ['Av. Louise 12'];
        yield 'tiret' => ['Rue Saint-Jean 4'];
        yield 'néerlandais' => ['Sint-Pietersnieuwstraat 33 bus 0.2'];
    }

    #[DataProvider('adressesRefusees')]
    public function testAdresseRefusee(string $valeur): void
    {
        $this->assertCount(1, $this->validateur()->validateProperty($this->commande(line1: $valeur), 'line1'));
        $this->assertCount(1, $this->validateur()->validateProperty($this->commande(line2: $valeur), 'line2'));
        $this->assertCount(1, $this->validateur()->validateProperty($this->commande(city: $valeur), 'city'));
    }

    #[DataProvider('adressesBelgesAcceptees')]
    public function testAdresseBelgeAcceptee(string $valeur): void
    {
        $this->assertCount(0, $this->validateur()->validateProperty($this->commande(line1: $valeur), 'line1'));
        $this->assertCount(0, $this->validateur()->validateProperty($this->commande(line2: $valeur), 'line2'));
    }

    public function testVillesBelgesAcceptees(): void
    {
        foreach (['Bruxelles', 'Liège', 'Sint-Gillis', 'Braine-l\'Alleud', 'La Louvière', 'Ottignies-Louvain-la-Neuve'] as $ville) {
            $this->assertCount(0, $this->validateur()->validateProperty($this->commande(city: $ville), 'city'), $ville);
        }
    }

    #[DataProvider('nomsRefuses')]
    public function testNomRefuseALInscription(string $valeur): void
    {
        $donnees = new RegistrationData('a@example.com', $valeur, $valeur, 'Vent-Anche-2026-xq!');

        $this->assertCount(1, $this->validateur()->validateProperty($donnees, 'firstName'));
        $this->assertCount(1, $this->validateur()->validateProperty($donnees, 'lastName'));
    }

    /** @return iterable<string, array{string}> */
    public static function nomsRefuses(): iterable
    {
        yield 'chiffres' => ['Jean2'];
        yield 'url' => ['Cliquez https://evil.example'];
        yield 'email' => ['jean@evil.example'];
        yield 'balise' => ['<b>Jean</b>'];
    }

    public function testNomsLegitimesAcceptesALInscription(): void
    {
        foreach (['Jean', 'Marie-Claire', 'O\'Brien', 'D’Hondt', 'Éloïse', 'Jr.'] as $nom) {
            $donnees = new RegistrationData('a@example.com', $nom, $nom, 'Vent-Anche-2026-xq!');
            $this->assertCount(0, $this->validateur()->validateProperty($donnees, 'firstName'), $nom);
            $this->assertCount(0, $this->validateur()->validateProperty($donnees, 'lastName'), $nom);
        }
    }
}
