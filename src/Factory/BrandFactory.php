<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Brand;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Brand>
 */
final class BrandFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Brand::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->unique()->company(),
        ];
    }

    protected function initialize(): static
    {
        // Le slug est dérivé du nom, sauf s'il est fourni explicitement.
        return $this->afterInstantiate(static function (Brand $marque): void {
            if ('' === $marque->getSlug()) {
                $marque->setSlug(strtolower((new AsciiSlugger())->slug($marque->getName())->toString()));
            }
        });
    }
}
