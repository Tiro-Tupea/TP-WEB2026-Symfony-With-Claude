<?php

declare(strict_types=1);

namespace App\Entity;

use App\Pricing\Vat;
use App\Repository\OrderItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ligne de commande : snapshot immuable du produit au moment de l'achat.
 * Construite uniquement via Order::addItem() ; aucun setter.
 */
#[ORM\Entity(repositoryClass: OrderItemRepository::class)]
#[ORM\Table(name: 'order_item')]
#[ORM\Index(name: 'idx_order_item_order', columns: ['order_id'])]
#[ORM\Index(name: 'idx_order_item_product', columns: ['product_id'])]
class OrderItem
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', nullable: true, onDelete: 'SET NULL')]
    private ?Product $product;

    #[ORM\Column(length: 150)]
    private string $productName;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $productImage;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $productBrand;

    /** Prix unitaire TTC en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $unitPriceInCents;

    /** Taux de TVA figé à l'achat, en points de base. */
    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    private int $vatRateBasisPoints;

    /** TVA contenue dans le total de la ligne, en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    private int $taxInCents;

    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true])]
    #[Assert\Positive]
    private int $quantity;

    /**
     * @internal Utiliser Order::addItem().
     */
    public function __construct(Order $order, Product $product, int $quantity)
    {
        $this->id = Uuid::v7();
        $this->order = $order;
        $this->product = $product;
        $this->productName = $product->getName();
        $this->productImage = $product->getImageFilename();
        $this->productBrand = $product->getBrand()?->getName();
        $this->unitPriceInCents = $product->getPriceInCents();
        $this->vatRateBasisPoints = $product->getVatRate()->value;
        $this->quantity = $quantity;
        $this->taxInCents = Vat::extractFromGross($this->unitPriceInCents * $quantity, $this->vatRateBasisPoints);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getProductBrand(): ?string
    {
        return $this->productBrand;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getVatRateBasisPoints(): int
    {
        return $this->vatRateBasisPoints;
    }

    public function getTaxInCents(): int
    {
        return $this->taxInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }

    public function getLineTotalExclTaxInCents(): int
    {
        return $this->getLineTotalInCents() - $this->taxInCents;
    }
}
