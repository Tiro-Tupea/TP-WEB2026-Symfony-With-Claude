<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\ProductPage;
use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs les plus récents (UUIDv7 : tri chronologique via createdAt).
     *
     * @return list<Product>
     */
    public function findLatestActive(int $limit): array
    {
        return $this->activeWithRelations()
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Page de produits actifs, catégorie et marque chargées dans la même requête.
     */
    public function paginateActive(int $page, int $perPage, ?Category $category = null): ProductPage
    {
        $qb = $this->activeWithRelations()
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $category) {
            $qb->andWhere('p.category = :category')->setParameter('category', $category->getId(), 'uuid');
        }

        // Jointures ManyToOne uniquement : pas besoin de fetchJoinCollection.
        $paginator = new Paginator($qb, false);

        return new ProductPage(iterator_to_array($paginator, false), $page, $perPage, count($paginator));
    }

    private function activeWithRelations(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('c', 'b')
            ->innerJoin('p.category', 'c')
            ->leftJoin('p.brand', 'b')
            ->where('p.isActive = true');
    }
}
