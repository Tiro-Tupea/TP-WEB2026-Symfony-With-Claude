<?php

declare(strict_types=1);

namespace App\Service\Checkout;

use App\Entity\Order;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Lien de suivi signé (valable 30 jours) permettant à un invité de retrouver sa commande.
 */
final class OrderTrackingUrlGenerator
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
    ) {
    }

    public function generate(Order $order): string
    {
        $url = $this->urlGenerator->generate('app_order_track', ['id' => $order->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->uriSigner->sign($url, new \DateInterval('P30D'));
    }
}
