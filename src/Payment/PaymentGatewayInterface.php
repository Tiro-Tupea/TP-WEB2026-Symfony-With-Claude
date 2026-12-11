<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement. Les contrôleurs ne dépendent que de cette interface :
 * brancher Stripe (mode test, via le composant Webhook) revient à fournir une autre implémentation,
 * le résultat étant toujours traité par {@see PaymentProcessor}.
 */
interface PaymentGatewayInterface
{
    /**
     * Démarre le paiement d'une commande en attente de paiement.
     *
     * @return string URL vers laquelle rediriger le client
     */
    public function startPayment(Order $order): string;
}
