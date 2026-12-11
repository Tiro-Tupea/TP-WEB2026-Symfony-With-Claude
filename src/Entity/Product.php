<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\VatRate;
use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

/**
 * Instrument ou accessoire vendu, avec image (Vich) et stock.
 */
#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\Index(name: 'idx_product_category', columns: ['category_id'])]
#[ORM\Index(name: 'idx_product_brand', columns: ['brand_id'])]
#[ORM\Index(name: 'idx_product_active', columns: ['is_active'])]
#[ORM\HasLifecycleCallbacks]
#[Vich\Uploadable]
class Product
{
    /** Plafond de prix TTC (centimes) : 100 000,00 €, bien en deçà de INT UNSIGNED et des débordements de totaux. */
    public const MAX_PRICE_IN_CENTS = 10_000_000;

    /** Plafond de stock (unités). */
    public const MAX_STOCK = 100_000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(name: 'category_id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Category $category = null;

    /** Marque facultative. */
    #[ORM\ManyToOne(targetEntity: Brand::class)]
    #[ORM\JoinColumn(name: 'brand_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Brand $brand = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private string $name = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 5000)]
    private ?string $description = null;

    /** Prix de vente TTC en centimes (1999 = 19,99 €). */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    #[Assert\NotNull]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(self::MAX_PRICE_IN_CENTS, message: 'Le prix ne peut pas dépasser 100 000,00 €.')]
    private int $priceInCents = 0;

    /** Taux de TVA applicable (points de base) ; le prix TTC l'inclut. */
    #[ORM\Column(type: Types::SMALLINT, enumType: VatRate::class, options: ['unsigned' => true, 'default' => 2100])]
    #[Assert\NotNull]
    private VatRate $vatRate = VatRate::Standard;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::MAX_STOCK, message: 'Le stock ne peut pas dépasser {{ compared_value }} unités.')]
    private int $stock = 0;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $imageFilename = null;

    /** Fichier téléversé (non mappé en base, géré par Vich). */
    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '2M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxWidth: 4000,
        maxHeight: 4000,
        detectCorrupted: true,
        corruptedMessage: 'Le fichier image est corrompu ou illisible.',
        maxWidthMessage: 'L\'image est trop large ({{ width }} px) : maximum {{ max_width }} px.',
        maxHeightMessage: 'L\'image est trop haute ({{ height }} px) : maximum {{ max_height }} px.',
    )]
    private ?File $imageFile = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getBrand(): ?Brand
    {
        return $this->brand;
    }

    public function setBrand(?Brand $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getVatRate(): VatRate
    {
        return $this->vatRate;
    }

    public function setVatRate(VatRate $vatRate): static
    {
        $this->vatRate = $vatRate;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    /**
     * Décrémente le stock ; lève une exception si le stock est insuffisant.
     */
    public function decreaseStock(int $quantity): static
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité à retirer doit être strictement positive.');
        }
        if ($quantity > $this->stock) {
            throw new \DomainException(\sprintf('Stock insuffisant pour « %s » : %d demandé(s), %d disponible(s).', $this->name, $quantity, $this->stock));
        }

        $this->stock -= $quantity;

        return $this;
    }

    /**
     * Réincrémente le stock (annulation, remboursement).
     */
    public function increaseStock(int $quantity): static
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être strictement positive.');
        }

        if ($this->stock + $quantity > self::MAX_STOCK) {
            throw new \DomainException(\sprintf('Le stock ne peut pas dépasser %d unités.', self::MAX_STOCK));
        }

        $this->stock += $quantity;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    /**
     * Met à jour `updatedAt` quand un fichier est fourni : sans cela Doctrine
     * ne détecte aucun changement et Vich ne déplace pas le fichier.
     */
    public function setImageFile(?File $imageFile = null): static
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
