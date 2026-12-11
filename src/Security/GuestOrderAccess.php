<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Order;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Mémorise en session les commandes passées (invité ou non) pour en autoriser la consultation.
 */
final class GuestOrderAccess
{
    private const SESSION_KEY = 'order_access';
    private const MAX_ORDERS = 10;

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function grant(Order $order): void
    {
        $session = $this->requestStack->getSession();
        $ids = array_values(array_filter(
            $session->get(self::SESSION_KEY, []),
            static fn (mixed $id): bool => \is_string($id),
        ));
        $id = $order->getId()->toRfc4122();
        $ids = array_values(array_diff($ids, [$id]));
        $ids[] = $id;

        $session->set(self::SESSION_KEY, \array_slice($ids, -self::MAX_ORDERS));
    }

    /** Oublie les commandes accordées à cette session (ex. à la connexion d'un autre compte). */
    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    public function isGranted(Order $order): bool
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession() || !$request->hasPreviousSession() && !$request->getSession()->isStarted()) {
            return false;
        }

        $ids = $request->getSession()->get(self::SESSION_KEY, []);

        return \is_array($ids) && \in_array($order->getId()->toRfc4122(), $ids, true);
    }
}
