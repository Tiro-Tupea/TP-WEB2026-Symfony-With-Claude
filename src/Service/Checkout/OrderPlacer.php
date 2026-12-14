<?php

declare(strict_types=1);

namespace App\Service\Checkout;

use App\Dto\CheckoutData;
use App\Entity\Order;
use App\Entity\User;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\ShippingCostCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier en commande (snapshot des lignes, port, transition `submit`) dans une transaction.
 */
final class OrderPlacer
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CartService $cart,
        private readonly ProductRepository $products,
        private readonly ShippingCostCalculator $shipping,
        private readonly OrderReferenceGenerator $references,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @throws EmptyCartException
     * @throws CartChangedException
     */
    public function place(CheckoutData $data, ?User $customer): Order
    {
        $quantities = $this->cart->getQuantities();
        if ([] === $quantities) {
            throw new EmptyCartException();
        }

        $found = $this->products->findActiveByIds(array_map(Uuid::fromString(...), array_keys($quantities)));
        $problems = [];
        $translatable = [];
        foreach ($quantities as $key => $quantity) {
            $product = $found[$key] ?? null;
            if (null === $product) {
                $problems[] = 'Un produit de votre panier n\'est plus disponible.';
                $translatable[] = new TranslatableMessage('error.checkout.product_gone', [], 'messages');
            } elseif ($product->getStock() < $quantity) {
                $problems[] = \sprintf('Stock insuffisant pour « %s » (%d disponible).', $product->getName(), $product->getStock());
                $translatable[] = new TranslatableMessage('error.checkout.insufficient_stock', ['name' => $product->getName(), 'stock' => $product->getStock()], 'messages');
            }
        }
        if ([] !== $problems) {
            throw new CartChangedException($problems, $translatable);
        }

        $reference = $this->references->generate();
        $address = $data->toAddress();

        /** @var Order $order */
        $order = $this->em->wrapInTransaction(function () use ($customer, $data, $reference, $address, $quantities, $found): Order {
            $order = null === $customer
                ? new Order($reference, $data->email, $data->firstName, $data->lastName, $address)
                : Order::forCustomer($reference, $customer, $address);

            foreach ($quantities as $key => $quantity) {
                $order->addItem($found[$key], $quantity);
            }
            $this->shipping->applyTo($order);

            $this->em->persist($order);
            // Lève NotEnabledTransitionException si la garde échoue : la transaction est annulée.
            $this->orderProcess->apply($order, 'submit');

            return $order;
        });

        // Le panier n'est vidé qu'une fois la commande validée en base.
        $this->cart->clear();

        return $order;
    }
}
