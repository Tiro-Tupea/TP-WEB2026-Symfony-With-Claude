<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\Order;

/**
 * Instantané scalaire d'une commande pour le contexte des `TemplatedEmail`.
 *
 * Le transport mailer est asynchrone en production : le message est sérialisé puis rendu par le worker.
 * Le contexte ne doit donc contenir ni entité ni collection Doctrine (données non chargées, objets
 * persistants sérialisés dans la file). Construit au moment de l'envoi, montants en centimes (`int`).
 */
final readonly class OrderEmailSnapshot
{
    /**
     * @param list<OrderEmailItem> $items
     */
    public function __construct(
        public string $reference,
        public string $customerFirstName,
        public array $items,
        public int $subtotalInCents,
        public int $shippingInCents,
        public int $totalTaxInCents,
        public int $totalInCents,
        public OrderEmailAddress $shippingAddress,
    ) {
    }

    public static function fromOrder(Order $order): self
    {
        return new self(
            $order->getReference(),
            $order->getCustomerFirstName(),
            array_values(array_map(OrderEmailItem::fromOrderItem(...), $order->getItems()->toArray())),
            $order->getSubtotalInCents(),
            $order->getShippingInCents(),
            $order->getTotalTaxInCents(),
            $order->getTotalInCents(),
            OrderEmailAddress::fromAddress($order->getShippingAddress()),
        );
    }
}
