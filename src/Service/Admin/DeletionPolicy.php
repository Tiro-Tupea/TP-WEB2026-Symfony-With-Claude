<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Règles de suppression du back-office : retourne la raison du refus, ou null si la suppression est permise.
 */
final class DeletionPolicy
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdminUserGuard $userGuard,
    ) {
    }

    public function refusalReason(object $entity, ?User $actor): ?string
    {
        return match (true) {
            $entity instanceof Product => $this->count(OrderItem::class, 'product', $entity) > 0
                ? 'Ce produit figure dans des commandes : désactivez-le plutôt que de le supprimer.'
                : null,
            $entity instanceof Category => $this->count(Product::class, 'category', $entity) > 0
                ? 'Cette catégorie contient des produits : déplacez-les ou supprimez-les d\'abord.'
                : null,
            $entity instanceof Brand => $this->count(Product::class, 'brand', $entity) > 0
                ? 'Cette marque est utilisée par des produits : retirez-la de ces produits d\'abord.'
                : null,
            $entity instanceof User => match (true) {
                $this->userGuard->isSelf($entity, $actor) => 'Vous ne pouvez pas supprimer votre propre compte.',
                $this->userGuard->isLastAdmin($entity) => 'Il doit rester au moins un administrateur : suppression refusée.',
                default => null,
            },
            default => null,
        };
    }

    private function count(string $class, string $association, Product|Category|Brand $target): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(e.id)')
            ->from($class, 'e')
            ->where(\sprintf('e.%s = :target', $association))
            ->setParameter('target', $target->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
