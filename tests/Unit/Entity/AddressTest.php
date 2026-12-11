<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Embeddable\Address;
use PHPUnit\Framework\TestCase;

final class AddressTest extends TestCase
{
    public function testLesValeursSontRognees(): void
    {
        $adresse = new Address('  Jean Dupont ', ' Rue de la Loi 16 ', '  Bte 3 ', ' 1000 ', ' Bruxelles ', 'BE', ' +32 2 123 45 67 ');

        $this->assertSame('Jean Dupont', $adresse->getRecipientName());
        $this->assertSame('Rue de la Loi 16', $adresse->getLine1());
        $this->assertSame('Bte 3', $adresse->getLine2());
        $this->assertSame('1000', $adresse->getPostalCode());
        $this->assertSame('Bruxelles', $adresse->getCity());
        $this->assertSame('+32 2 123 45 67', $adresse->getPhone());
    }

    public function testLePaysParDefautEstLaBelgique(): void
    {
        $this->assertSame('BE', (new Address('A B', 'Rue 1', null, '1000', 'Bruxelles'))->getCountryCode());
    }

    public function testLeCodePaysEstNormaliseEnMajuscules(): void
    {
        $this->assertSame('FR', (new Address('A B', 'Rue 1', null, '75001', 'Paris', ' fr '))->getCountryCode());
    }

    public function testLesChampsFacultatifsVidesDeviennentNull(): void
    {
        $adresse = new Address('A B', 'Rue 1', '   ', '1000', 'Bruxelles', 'BE', '');

        $this->assertNull($adresse->getLine2());
        $this->assertNull($adresse->getPhone());
    }

    public function testChampObligatoireVideEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Address('A B', '   ', null, '1000', 'Bruxelles');
    }

    public function testNomDuDestinataireVideEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Address('', 'Rue 1', null, '1000', 'Bruxelles');
    }

    public function testCodePaysInvalideEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Address('A B', 'Rue 1', null, '1000', 'Bruxelles', 'BEL');
    }

    public function testLAdresseEstImmuable(): void
    {
        $classe = new \ReflectionClass(Address::class);
        foreach ($classe->getProperties() as $propriete) {
            $this->assertTrue($propriete->isReadOnly(), \sprintf('La propriété %s doit être readonly.', $propriete->getName()));
        }
        foreach ($classe->getMethods(\ReflectionMethod::IS_PUBLIC) as $methode) {
            $this->assertStringStartsNotWith('set', $methode->getName(), 'Aucun setter attendu sur une adresse immuable.');
        }
    }
}
