<?php

declare(strict_types=1);

namespace App\Service\Checkout;

use App\Repository\OrderRepository;
use Psr\Clock\ClockInterface;

/**
 * Génère une référence de commande non devinable : CMD-YYYYMMDD-XXXXXX.
 */
final class OrderReferenceGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ClockInterface $clock,
    ) {
    }

    public function generate(): string
    {
        $date = $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Brussels'))->format('Ymd');
        $randomizer = new \Random\Randomizer();

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; ++$attempt) {
            $reference = \sprintf('CMD-%s-%s', $date, $randomizer->getBytesFromString(self::ALPHABET, 6));
            if (!$this->orders->referenceExists($reference)) {
                return $reference;
            }
        }

        throw new \RuntimeException('Impossible de générer une référence de commande unique.');
    }
}
