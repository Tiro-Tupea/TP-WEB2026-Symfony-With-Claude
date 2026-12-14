<?php

declare(strict_types=1);

namespace App\Service\Checkout;

use App\Entity\Order;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Lien de suivi signé (valable 7 jours) permettant à un invité de retrouver sa commande.
 */
final class OrderTrackingUrlGenerator
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * @param string|null $locale locale de l'URL (locale courante par défaut) ; passée explicitement pour fonctionner hors requête
     */
    public function generate(Order $order, ?string $locale = null, ?\DateTimeImmutable $expiresAt = null): string
    {
        $url = $this->urlGenerator->generate('app_order_track', [
            'id' => $order->getId()->toRfc4122(),
            '_locale' => $locale ?? $this->localeSwitcher->getLocale(),
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->uriSigner->sign($url, $expiresAt ?? new \DateInterval('P7D'));
    }
}
