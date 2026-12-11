<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CheckoutData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class CheckoutDataTest extends TestCase
{
    /**
     * @param list<string> $groupes
     *
     * @return array<string, list<string>>
     */
    private function violations(CheckoutData $donnees, array $groupes = ['Default']): array
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $champs = [];
        foreach ($validateur->validate($donnees, null, $groupes) as $violation) {
            $champs[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $champs;
    }

    /** @param array<string, mixed> $surcharge */
    private function valide(array $surcharge = []): CheckoutData
    {
        return new CheckoutData(...array_merge([
            'email' => 'jean@example.com',
            'firstName' => 'Jean',
            'lastName' => 'Dupont',
            'recipientName' => 'Jean Dupont',
            'line1' => 'Rue de la Loi 16',
            'postalCode' => '1000',
            'city' => 'Bruxelles',
        ], $surcharge));
    }

    public function testDonneesValidesSansViolation(): void
    {
        $this->assertSame([], $this->violations($this->valide(), ['Default', 'guest']));
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function codesPostaux(): iterable
    {
        yield '1000 valide' => ['1000', true];
        yield '9999 valide' => ['9999', true];
        yield '0999 refusé (commence par 0)' => ['0999', false];
        yield '10000 refusé (5 chiffres)' => ['10000', false];
        yield 'B-1000 refusé (préfixe pays)' => ['B-1000', false];
        yield '999 refusé (3 chiffres)' => ['999', false];
        yield 'abcd refusé' => ['abcd', false];
        yield 'saut de ligne final refusé' => ["1000\n", false];
    }

    #[DataProvider('codesPostaux')]
    public function testCodePostalBelge(string $codePostal, bool $attendu): void
    {
        $violations = $this->violations($this->valide(['postalCode' => $codePostal]));

        $this->assertSame($attendu, !isset($violations['postalCode']), \sprintf('Le code postal « %s » doit être %s.', $codePostal, $attendu ? 'accepté' : 'refusé'));
    }

    public function testCodePostalVideEstRefuse(): void
    {
        $this->assertArrayHasKey('postalCode', $this->violations($this->valide(['postalCode' => ''])));
    }

    public function testLesChampsInviteSontIgnoresHorsDuGroupeGuest(): void
    {
        $client = $this->valide(['email' => '', 'firstName' => '', 'lastName' => '']);

        $this->assertSame([], $this->violations($client), 'Un client connecté n\'a pas à fournir email, prénom et nom.');
    }

    public function testLesChampsInviteSontObligatoiresDansLeGroupeGuest(): void
    {
        $invite = $this->valide(['email' => '', 'firstName' => '', 'lastName' => '']);

        $violations = $this->violations($invite, ['Default', 'guest']);

        $this->assertArrayHasKey('email', $violations);
        $this->assertArrayHasKey('firstName', $violations);
        $this->assertArrayHasKey('lastName', $violations);
    }

    public function testEmailInvalideRefuseDansLeGroupeGuest(): void
    {
        $this->assertArrayHasKey('email', $this->violations($this->valide(['email' => 'pas-un-email']), ['Default', 'guest']));
    }

    /**
     * @return iterable<string, array{0: ?string, 1: bool}>
     */
    public static function telephones(): iterable
    {
        yield 'absent' => [null, true];
        yield 'international' => ['+32 2 123 45 67', true];
        yield 'avec points' => ['02.123.45.67', true];
        yield 'avec lettres' => ['abc', false];
        yield 'trop court' => ['12345', false];
        yield 'saut de ligne final' => ["+32 2 123 45 67\n", false];
        yield 'injection' => ['<script>alert(1)</script>', false];
    }

    #[DataProvider('telephones')]
    public function testTelephoneFacultatif(?string $telephone, bool $attendu): void
    {
        $violations = $this->violations($this->valide(['phone' => $telephone]));

        $this->assertSame($attendu, !isset($violations['phone']));
    }

    public function testChampsObligatoiresDeLAdresse(): void
    {
        $violations = $this->violations(new CheckoutData());

        foreach (['recipientName', 'line1', 'postalCode', 'city'] as $champ) {
            $this->assertArrayHasKey($champ, $violations, \sprintf('Le champ « %s » est obligatoire.', $champ));
        }
        $this->assertArrayNotHasKey('line2', $violations);
        $this->assertArrayNotHasKey('phone', $violations);
    }

    public function testLongueursMaximales(): void
    {
        $violations = $this->violations($this->valide(['line1' => str_repeat('a', 256), 'city' => str_repeat('a', 101), 'recipientName' => str_repeat('a', 151)]));

        $this->assertArrayHasKey('line1', $violations);
        $this->assertArrayHasKey('city', $violations);
        $this->assertArrayHasKey('recipientName', $violations);
    }

    public function testToAddressToujoursEnBelgique(): void
    {
        $adresse = $this->valide(['line2' => 'Bte 3', 'phone' => '+32 2 123 45 67'])->toAddress();

        $this->assertSame('BE', $adresse->getCountryCode());
        $this->assertSame('Jean Dupont', $adresse->getRecipientName());
        $this->assertSame('Rue de la Loi 16', $adresse->getLine1());
        $this->assertSame('Bte 3', $adresse->getLine2());
        $this->assertSame('1000', $adresse->getPostalCode());
        $this->assertSame('Bruxelles', $adresse->getCity());
        $this->assertSame('+32 2 123 45 67', $adresse->getPhone());
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function noms(): iterable
    {
        yield 'simple' => ['Dupont', true];
        yield 'accentué' => ['Élodie Müller', true];
        yield 'apostrophe droite' => ['O\'Brien', true];
        yield 'apostrophe typographique' => ['D’Artagnan', true];
        yield 'trait d\'union' => ['Jean-Luc', true];
        yield 'avec point' => ['J. R. Tolkien', true];
        yield 'adresse email' => ['victime@example.com', false];
        yield 'chiffres' => ['Jean123', false];
        yield 'balise' => ['<script>', false];
        yield 'saut de ligne' => ["Jean\nBcc: x@example.com", false];
        yield 'saut de ligne final' => ["Jean\n", false];
        yield 'url' => ['http://evil.example', false];
    }

    #[DataProvider('noms')]
    public function testPrenomNomEtDestinataireRestreintsAuxCaracteresDeNom(string $nom, bool $attendu): void
    {
        $violations = $this->violations($this->valide(['firstName' => $nom, 'lastName' => $nom, 'recipientName' => $nom]), ['Default', 'guest']);

        foreach (['firstName', 'lastName', 'recipientName'] as $champ) {
            $this->assertSame($attendu, !isset($violations[$champ]), \sprintf('« %s » dans %s doit être %s.', $nom, $champ, $attendu ? 'accepté' : 'refusé'));
        }
    }

    public function testEmailNormaliseEnMinusculesSansEspaces(): void
    {
        $this->assertSame('jean@example.com', $this->valide(['email' => '  Jean@Example.COM '])->normalizedEmail());
    }
}
