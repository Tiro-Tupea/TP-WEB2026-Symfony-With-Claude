<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Embeddable\Address;
use App\Enum\OrderStatus;
use App\Pricing\Vat;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Commande d'un client ; le statut est piloté exclusivement par le workflow `order_process`.
 */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\UniqueConstraint(name: 'uniq_order_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_order_customer_created', columns: ['customer_id', 'created_at'])]
#[ORM\Index(name: 'idx_order_customer_email', columns: ['customer_email'])]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^CMD-\d{8}-[A-Z0-9]{6}$/')]
    private string $reference;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $customer;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $customerEmail;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $customerFirstName;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $customerLastName;

    #[ORM\Embedded(class: Address::class, columnPrefix: 'shipping_')]
    #[Assert\Valid]
    private Address $shippingAddress;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    #[Assert\Valid]
    #[Assert\Count(min: 1, groups: ['checkout'])]
    private Collection $items;

    /** Sous-total TTC des lignes, en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $subtotalInCents = 0;

    /** Frais de port TTC, en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $shippingInCents = 0;

    /** Taux de TVA des frais de port, en points de base. */
    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\Range(min: 0, max: 10000)]
    private int $shippingVatRateBasisPoints = 0;

    /** TVA contenue dans les frais de port, en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $shippingTaxInCents = 0;

    /** TVA totale de la commande, en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $totalTaxInCents = 0;

    /** Total HT, en centimes. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $totalExclTaxInCents = 0;

    /** Total TTC (lignes + port), en centimes ; recalculé à chaque modification. */
    #[ORM\Column(type: Types::INTEGER, options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $totalInCents = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $reference,
        string $customerEmail,
        string $customerFirstName,
        string $customerLastName,
        Address $shippingAddress,
        ?User $customer = null,
    ) {
        $this->id = Uuid::v7();
        $this->reference = $reference;
        $this->customerEmail = $customerEmail;
        $this->customerFirstName = $customerFirstName;
        $this->customerLastName = $customerLastName;
        $this->shippingAddress = $shippingAddress;
        $this->customer = $customer;
        $this->items = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    /**
     * Commande d'un client connecté : recopie ses coordonnées (snapshot).
     */
    public static function forCustomer(string $reference, User $customer, Address $shippingAddress): self
    {
        return new self(
            $reference,
            $customer->getEmail(),
            $customer->getFirstName(),
            $customer->getLastName(),
            $shippingAddress,
            $customer,
        );
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getCustomer(): ?User
    {
        return $this->customer;
    }

    /** Commande passée sans compte (ou compte supprimé depuis). */
    public function isGuest(): bool
    {
        return null === $this->customer;
    }

    public function getCustomerEmail(): string
    {
        return $this->customerEmail;
    }

    public function getCustomerFirstName(): string
    {
        return $this->customerFirstName;
    }

    public function getCustomerLastName(): string
    {
        return $this->customerLastName;
    }

    public function getShippingAddress(): Address
    {
        return $this->shippingAddress;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * Lecture du marking pour le workflow `order_process` (marking store `method`).
     *
     * @internal Réservé au workflow.
     */
    public function getMarking(): OrderStatus
    {
        return $this->status;
    }

    /**
     * Écriture du marking par le workflow `order_process` uniquement.
     *
     * @internal Ne jamais appeler directement : passer par `$workflow->apply()`.
     *
     * @param array<string, mixed> $context
     */
    public function setMarking(OrderStatus $marking, array $context = []): void
    {
        $this->status = $marking;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * Ajoute une ligne (snapshot du produit) ; uniquement à l'état `cart`.
     */
    public function addItem(Product $product, int $quantity): OrderItem
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Des lignes ne peuvent être ajoutées qu\'à une commande à l\'état « cart ».');
        }

        foreach ($this->items as $existing) {
            if ($existing->getProduct()?->getId()->equals($product->getId())) {
                throw new \LogicException(sprintf('Le produit « %s » est déjà présent dans la commande.', $product->getName()));
            }
        }

        $item = new OrderItem($this, $product, $quantity);
        $this->items->add($item);
        $this->recalculateTotals();

        return $item;
    }

    /**
     * Fixe les frais de port TTC et leur taux de TVA ; uniquement à l'état `cart`.
     */
    public function applyShipping(int $feeInCents, int $vatRateBasisPoints): void
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Les frais de port ne peuvent être modifiés que sur une commande à l\'état « cart ».');
        }
        if ($feeInCents < 0) {
            throw new \InvalidArgumentException('Les frais de port ne peuvent pas être négatifs.');
        }
        if ($vatRateBasisPoints < 0 || $vatRateBasisPoints > 10000) {
            throw new \InvalidArgumentException('Le taux de TVA doit être compris entre 0 et 10000 points de base.');
        }

        $this->shippingInCents = $feeInCents;
        $this->shippingVatRateBasisPoints = $vatRateBasisPoints;
        $this->shippingTaxInCents = Vat::extractFromGross($feeInCents, $vatRateBasisPoints);
        $this->recalculateTotals();
    }

    public function getSubtotalInCents(): int
    {
        return $this->subtotalInCents;
    }

    public function getShippingInCents(): int
    {
        return $this->shippingInCents;
    }

    public function getShippingVatRateBasisPoints(): int
    {
        return $this->shippingVatRateBasisPoints;
    }

    public function getShippingTaxInCents(): int
    {
        return $this->shippingTaxInCents;
    }

    public function getTotalTaxInCents(): int
    {
        return $this->totalTaxInCents;
    }

    public function getTotalExclTaxInCents(): int
    {
        return $this->totalExclTaxInCents;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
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

    private function recalculateTotals(): void
    {
        $subtotal = 0;
        $itemsTax = 0;
        foreach ($this->items as $item) {
            $subtotal += $item->getLineTotalInCents();
            $itemsTax += $item->getTaxInCents();
        }

        $this->subtotalInCents = $subtotal;
        $this->totalInCents = $subtotal + $this->shippingInCents;
        $this->totalTaxInCents = $itemsTax + $this->shippingTaxInCents;
        $this->totalExclTaxInCents = $this->totalInCents - $this->totalTaxInCents;
    }
}
