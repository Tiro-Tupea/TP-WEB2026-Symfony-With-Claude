<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Traite le résultat d'un paiement (quelle que soit la passerelle) en appliquant les transitions du workflow.
 * La décrémentation du stock et l'email sont faits par l'abonné de `workflow.order_process.completed.pay`.
 */
final class PaymentProcessor
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @throws PaymentException si la commande n'est plus payable ou si le stock est devenu insuffisant
     */
    public function process(Order $order, PaymentResult $result): void
    {
        match ($result) {
            PaymentResult::Success => $this->pay($order),
            PaymentResult::Abandoned => $this->abandon($order),
            PaymentResult::Failure => $this->assertPayable($order),
        };
    }

    private function pay(Order $order): void
    {
        $this->em->wrapInTransaction(function () use ($order): void {
            // Verrou sur la commande puis sur les produits (triés par id : pas d'interblocage entre paiements concurrents).
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $this->assertPayable($order);

            $products = $this->lockProducts($order);
            foreach ($order->getItems() as $item) {
                $product = $item->getProduct();
                if (null === $product) {
                    continue;
                }
                $locked = $products[$product->getId()->toRfc4122()] ?? $product;
                if ($item->getQuantity() > $locked->getStock()) {
                    throw new PaymentException(\sprintf('Stock insuffisant pour « %s » : le paiement n\'a pas été effectué.', $item->getProductName()), 'error.payment.insufficient_stock', ['name' => $item->getProductName()]);
                }
            }

            $this->orderProcess->apply($order, 'pay');
        });
    }

    private function abandon(Order $order): void
    {
        $this->em->wrapInTransaction(function () use ($order): void {
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $this->assertPayable($order);
            $this->orderProcess->apply($order, 'cancel');
        });
    }

    private function assertPayable(Order $order): void
    {
        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            throw new PaymentException(\sprintf('La commande %s n\'est pas en attente de paiement (statut : %s).', $order->getReference(), $order->getStatus()->label()), 'error.payment.not_pending', ['reference' => $order->getReference(), 'status' => $order->getStatus()]);
        }
    }

    /**
     * Relit les produits de la commande avec un verrou d'écriture, ordonnés par id.
     *
     * @return array<string, Product>
     */
    private function lockProducts(Order $order): array
    {
        $ids = [];
        foreach ($order->getItems() as $item) {
            /** @var OrderItem $item */
            if (null !== $item->getProduct()) {
                $ids[] = $item->getProduct()->getId()->toBinary();
            }
        }
        if ([] === $ids) {
            return [];
        }

        /** @var list<Product> $products */
        $products = $this->em->createQueryBuilder()
            ->select('p')
            ->from(Product::class, 'p')
            ->where('p.id IN (:ids)')
            ->orderBy('p.id', 'ASC')
            ->setParameter('ids', $ids, ArrayParameterType::BINARY)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        $indexed = [];
        foreach ($products as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }
}
