<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use App\Enum\VatRate;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Les prix sont des entiers en centimes, TTC (aucun float).
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'category' => CategoryFactory::new(),
            'brand' => BrandFactory::new(),
            'name' => self::faker()->unique()->words(3, true),
            'description' => self::faker()->paragraph(),
            'priceInCents' => self::faker()->numberBetween(500, 300000),
            'vatRate' => VatRate::Standard,
            'stock' => self::faker()->numberBetween(1, 30),
            'isActive' => true,
        ];
    }
}
