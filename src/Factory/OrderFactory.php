<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Construit une commande via son constructeur et `Order::addItem()` (les lignes sont des snapshots).
 * Le statut n'est jamais forcé : la commande reste à l'état initial `cart`.
 *
 * Attributs spécifiques : `customer` (?User, null = invité) et `items` (liste de paires [Product, quantité]).
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    /** Frais de port TTC par défaut, en centimes (cf. ADR 0002). */
    public const FRAIS_PORT_FORFAIT = 990;
    /** Sous-total TTC (centimes) à partir duquel le port est offert. */
    public const SEUIL_PORT_GRATUIT = 30000;
    /** TVA du port, en points de base. */
    public const TVA_PORT = 2100;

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

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributs): Order {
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
            $reference = sprintf('CMD-%s-%s', (new \DateTimeImmutable())->format('Ymd'), strtoupper($faker->unique()->bothify('??????')));
            $reference = strtoupper(preg_replace('/[^A-Z0-9-]/i', '0', $reference));

            $commande = null === $client
                ? new Order($reference, $attributs['email'], $prenom, $nom, $adresse)
                : Order::forCustomer($reference, $client, $adresse);

            foreach ($attributs['items'] as [$produit, $quantite]) {
                $commande->addItem($produit, $quantite);
            }

            // Règle de port simplifiée (en attendant ShippingCostCalculator, étape 9).
            $port = $commande->getSubtotalInCents() >= self::SEUIL_PORT_GRATUIT ? 0 : self::FRAIS_PORT_FORFAIT;
            $commande->applyShipping($port, self::TVA_PORT);

            return $commande;
        });
    }
}
