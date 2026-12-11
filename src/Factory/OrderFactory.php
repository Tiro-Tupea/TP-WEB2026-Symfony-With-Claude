<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Service\Checkout\OrderReferenceGenerator;
use App\Service\ShippingCostCalculator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Construit une commande via son constructeur et `Order::addItem()` (les lignes sont des snapshots).
 * Le statut n'est jamais forcé : il évolue uniquement par les transitions du workflow `order_process`
 * (états `soumise()`, `annulee()`, `payee()` et `expediee()`). Nécessite un noyau Symfony démarré (services injectés).
 *
 * Attributs spécifiques : `customer` (?User, null = invité) et `items` (liste de paires [Product, quantité]).
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public function __construct(
        private readonly ShippingCostCalculator $shipping,
        private readonly OrderReferenceGenerator $references,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'customer' => null,
            'items' => [],
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'email' => self::faker()->unique()->userName().'@example.org',
        ];
    }

    /**
     * @param list<array{0: Product, 1: int}> $lignes
     */
    public function avecLignes(array $lignes): static
    {
        return $this->with(['items' => $lignes]);
    }

    public function pour(User $client): static
    {
        return $this->with(['customer' => $client]);
    }

    /** Commande soumise : transition `submit` (état `pending_payment`). */
    public function soumise(): static
    {
        return $this->afterInstantiate(function (Order $commande): void {
            $this->orderProcess->apply($commande, 'submit');
        });
    }

    /** Commande soumise puis annulée : transitions `submit` puis `cancel`. */
    public function annulee(): static
    {
        return $this->afterInstantiate(function (Order $commande): void {
            $this->orderProcess->apply($commande, 'submit');
            $this->orderProcess->apply($commande, 'cancel');
        });
    }

    /** Commande payée : `submit` puis `pay` (l'abonné décrémente le stock et envoie l'email). */
    public function payee(): static
    {
        return $this->afterInstantiate(function (Order $commande): void {
            $this->orderProcess->apply($commande, 'submit');
            $this->orderProcess->apply($commande, 'pay');
        });
    }

    /** Commande expédiée : `submit`, `pay` puis `ship`. */
    public function expediee(): static
    {
        return $this->afterInstantiate(function (Order $commande): void {
            $this->orderProcess->apply($commande, 'submit');
            $this->orderProcess->apply($commande, 'pay');
            $this->orderProcess->apply($commande, 'ship');
        });
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributs): Order {
            $faker = self::faker();
            /** @var User|null $client */
            $client = $attributs['customer'];

            $prenom = $client?->getFirstName() ?? $attributs['firstName'];
            $nom = $client?->getLastName() ?? $attributs['lastName'];
            $adresse = new Address(
                $prenom.' '.$nom,
                $faker->streetAddress(),
                null,
                (string) $faker->numberBetween(1000, 9992),
                $faker->city(),
                'BE',
                '+32 4'.$faker->numerify('## ## ## ##'),
            );
            $reference = $this->references->generate();

            $commande = null === $client
                ? new Order($reference, $attributs['email'], $prenom, $nom, $adresse)
                : Order::forCustomer($reference, $client, $adresse);

            foreach ($attributs['items'] as [$produit, $quantite]) {
                $commande->addItem($produit, $quantite);
            }

            $this->shipping->applyTo($commande);

            return $commande;
        });
    }
}
