<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->unique()->words(2, true),
            'description' => self::faker()->sentence(),
        ];
    }

    protected function initialize(): static
    {
        // Le slug est dérivé du nom, sauf s'il est fourni explicitement.
        return $this->afterInstantiate(static function (Category $categorie): void {
            if ('' === $categorie->getSlug()) {
                $categorie->setSlug(strtolower((new AsciiSlugger())->slug($categorie->getName())->toString()));
            }
        });
    }
}
