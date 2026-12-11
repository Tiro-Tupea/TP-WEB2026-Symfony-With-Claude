<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Indicateurs du tableau de bord d'administration.
 */
final class DashboardStats
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%app.admin.low_stock_threshold%')]
        private readonly int $lowStockThreshold,
    ) {
    }

    public function countOrders(OrderStatus $status): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(o.id)')
            ->from(Order::class, 'o')
            ->where('o.status = :status')
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Produits actifs dont le stock est au plus égal au seuil, les plus bas d'abord.
     *
     * @return list<Product>
     */
    public function lowStockProducts(int $limit = 10): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(Product::class, 'p')
            ->where('p.isActive = true')
            ->andWhere('p.stock <= :threshold')
            ->setParameter('threshold', $this->lowStockThreshold)
            ->orderBy('p.stock', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Dernières commandes soumises (hors paniers), les plus récentes d'abord.
     *
     * @return list<Order>
     */
    public function latestOrders(int $limit = 5): array
    {
        return $this->em->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.status != :cart')
            ->setParameter('cart', OrderStatus::Cart)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function getLowStockThreshold(): int
    {
        return $this->lowStockThreshold;
    }
}
