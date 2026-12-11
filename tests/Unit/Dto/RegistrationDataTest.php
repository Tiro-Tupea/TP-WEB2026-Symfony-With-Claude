<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\RegistrationData;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationDataTest extends KernelTestCase
{
    /**
     * @return array<string, list<string>>
     */
    private function violations(RegistrationData $donnees): array
    {
        /** @var ValidatorInterface $validateur */
        $validateur = static::getContainer()->get(ValidatorInterface::class);
        $champs = [];
        foreach ($validateur->validate($donnees) as $violation) {
            $champs[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $champs;
    }

    /**
     * @param array<string, string> $surcharge
     */
    private function valide(array $surcharge = []): RegistrationData
    {
        return new RegistrationData(...array_merge([
            'email' => 'jean@example.com',
            'firstName' => 'Jean',
            'lastName' => 'Dupont',
            'plainPassword' => 'Vent-Anche-2026-xq!',
        ], $surcharge));
    }

    public function testDonneesValidesSansViolation(): void
    {
        $this->assertSame([], $this->violations($this->valide()), 'Des données valides ne doivent produire aucune violation.');
    }

    public function testEmailInvalideEstRefuse(): void
    {
        $this->assertArrayHasKey('email', $this->violations($this->valide(['email' => 'pas-un-email'])));
    }

    public function testChampsVidesSontRefuses(): void
    {
        $violations = $this->violations(new RegistrationData());

        foreach (['email', 'firstName', 'lastName', 'plainPassword'] as $champ) {
            $this->assertArrayHasKey($champ, $violations, \sprintf('Le champ « %s » vide doit être refusé.', $champ));
        }
    }

    public function testMotDePasseDeOnzeCaracteresEstRefuse(): void
    {
        $violations = $this->violations($this->valide(['plainPassword' => str_repeat('a', 11)]));

        $this->assertArrayHasKey('plainPassword', $violations);
        $this->assertStringContainsString('12', $violations['plainPassword'][0]);
    }

    public function testMotDePasseDeDouzeCaracteresEstAccepte(): void
    {
        $this->assertArrayNotHasKey('plainPassword', $this->violations($this->valide(['plainPassword' => 'Vent&Anche-26!'])));
    }

    public function testMotDePasseDe4097CaracteresEstRefuse(): void
    {
        $this->assertArrayHasKey('plainPassword', $this->violations($this->valide(['plainPassword' => str_repeat('a', 4097)])));
    }

    public function testMotDePasseDe4096CaracteresEstAccepte(): void
    {
        $this->assertArrayNotHasKey('plainPassword', $this->violations($this->valide(['plainPassword' => 'Vent&Anche-26!'.str_repeat('a', 4082)])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function motsDePasseFaibles(): iterable
    {
        yield 'caractère répété' => ['aaaaaaaaaaaa'];
        yield 'douze espaces' => [str_repeat(' ', 12)];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('motsDePasseFaibles')]
    public function testMotDePasseFaibleDeDouzeCaracteresOuPlusEstRefuse(string $faible): void
    {
        $violations = $this->violations($this->valide(['plainPassword' => $faible]));

        $this->assertArrayHasKey('plainPassword', $violations);
        $this->assertContains('Ce mot de passe est trop faible.', $violations['plainPassword']);
    }
}
