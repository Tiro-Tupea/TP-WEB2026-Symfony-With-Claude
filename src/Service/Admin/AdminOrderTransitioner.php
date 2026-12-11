<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Order;
use Doctrine\DBAL\LockMode;
use App\EventSubscriber\OrderShippedSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique une transition de workflow décidée par un administrateur (liste blanche : ship, cancel, refund).
 * `pay` reste réservée au `PaymentProcessor` (verrous, contrôle et décrément du stock, email).
 *
 * Attention : une exception levée dans la transaction ferme l'EntityManager ; l'appelant ne doit plus toucher à Doctrine.
 */
final class AdminOrderTransitioner
{
    /** @var list<string> */
    public const TRANSITIONS = ['ship', 'cancel', 'refund'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
        private readonly OrderShippedSubscriber $shippedNotifier,
    ) {
    }

    /**
     * @throws AdminOrderTransitionException si la transition est interdite ou impossible
     */
    public function apply(Uuid $orderId, string $transition): Order
    {
        if (!in_array($transition, self::TRANSITIONS, true)) {
            throw new AdminOrderTransitionException(sprintf('La transition « %s » n\'est pas autorisée depuis le back-office.', $transition));
        }

        $this->shippedNotifier->discardPending();

        try {
            $order = $this->doApply($orderId, $transition);
        } catch (\Throwable $e) {
            // Transaction annulée : aucun email ne doit partir.
            $this->shippedNotifier->discardPending();

            throw $e;
        }

        // Après le commit seulement : l'envoi ne peut ni retarder les verrous ni annuler l'expédition.
        $this->shippedNotifier->sendPending();

        return $order;
    }

    private function doApply(Uuid $orderId, string $transition): Order
    {
        return $this->em->wrapInTransaction(function () use ($orderId, $transition): Order {
            $order = $this->em->find(Order::class, $orderId);
            if (null === $order) {
                throw new AdminOrderTransitionException('Commande introuvable.');
            }

            // Verrou sur la commande (même ordre que PaymentProcessor : commande d'abord) puis état relu.
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (!$this->orderProcess->can($order, $transition)) {
                throw new AdminOrderTransitionException(sprintf(
                    'Impossible d\'appliquer « %s » à la commande %s (statut : %s).',
                    $transition,
                    $order->getReference(),
                    $order->getStatus()->label(),
                ));
            }

            $this->orderProcess->apply($order, $transition);

            return $order;
        });
    }
}
