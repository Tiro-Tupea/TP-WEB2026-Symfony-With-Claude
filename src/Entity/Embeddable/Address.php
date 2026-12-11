<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adresse postale immuable (snapshot d'expédition d'une commande).
 */
#[ORM\Embeddable]
final class Address
{
    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private readonly string $recipientName;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private readonly string $line1;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private readonly ?string $line2;

    #[ORM\Column(length: 10)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 10)]
    private readonly string $postalCode;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private readonly string $city;

    #[ORM\Column(length: 2, options: ['fixed' => true])]
    #[Assert\Country]
    private readonly string $countryCode;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private readonly ?string $phone;

    public function __construct(
        string $recipientName,
        string $line1,
        ?string $line2,
        string $postalCode,
        string $city,
        string $countryCode = 'BE',
        ?string $phone = null,
    ) {
        $this->recipientName = self::required($recipientName, 'Le nom du destinataire');
        $this->line1 = self::required($line1, 'La ligne d\'adresse');
        $this->line2 = self::optional($line2);
        $this->postalCode = self::required($postalCode, 'Le code postal');
        $this->city = self::required($city, 'La ville');

        $countryCode = strtoupper(trim($countryCode));
        if (1 !== preg_match('/^[A-Z]{2}$/', $countryCode)) {
            throw new \InvalidArgumentException('Le code pays doit comporter deux lettres (ISO 3166-1 alpha-2).');
        }
        $this->countryCode = $countryCode;
        $this->phone = self::optional($phone);
    }

    public function getRecipientName(): string
    {
        return $this->recipientName;
    }

    public function getLine1(): string
    {
        return $this->line1;
    }

    public function getLine2(): ?string
    {
        return $this->line2;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    private static function required(string $value, string $label): string
    {
        $value = trim($value);
        if ('' === $value) {
            throw new \InvalidArgumentException(\sprintf('%s est obligatoire.', $label));
        }

        return $value;
    }

    private static function optional(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }
        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
