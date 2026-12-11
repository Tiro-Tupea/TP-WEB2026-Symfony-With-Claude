<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Product;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Ajustement relatif du stock (entrée ou sortie de marchandise) sous verrou pessimiste,
 * le même que celui du paiement : les deux opérations se sérialisent (pas de mise à jour perdue).
 *
 * Attention : une exception levée dans la transaction ferme l'EntityManager.
 */
final class StockAdjuster
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @throws StockAdjustmentException si le delta est nul, rendrait le stock négatif ou dépasserait le plafond
     */
    public function adjust(Uuid $productId, int $delta): Product
    {
        if (0 === $delta) {
            throw new StockAdjustmentException('La variation de stock ne peut pas être nulle.');
        }

        return $this->em->wrapInTransaction(function () use ($productId, $delta): Product {
            $product = $this->em->find(Product::class, $productId);
            if (null === $product) {
                throw new StockAdjustmentException('Produit introuvable.');
            }
            $this->em->refresh($product, LockMode::PESSIMISTIC_WRITE);

            if ($delta < 0 && -$delta > $product->getStock()) {
                throw new StockAdjustmentException(\sprintf('Stock insuffisant pour « %s » : %d en stock, retrait de %d demandé.', $product->getName(), $product->getStock(), -$delta));
            }

            if ($delta > 0 && $product->getStock() + $delta > Product::MAX_STOCK) {
                throw new StockAdjustmentException(\sprintf('Stock maximal dépassé pour « %s » : %d en stock, plafond de %d unités.', $product->getName(), $product->getStock(), Product::MAX_STOCK));
            }

            $delta > 0 ? $product->increaseStock($delta) : $product->decreaseStock(-$delta);

            return $product;
        });
    }
}
