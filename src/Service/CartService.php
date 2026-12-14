<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Cart\CartLine;
use App\Dto\Cart\CartSummary;
use App\Dto\ShippingQuote;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;

/**
 * Panier en session : uniquement des paires [uuid RFC 4122 => quantité].
 * Les prix sont toujours relus depuis les produits ; aucune réservation de stock.
 */
final class CartService
{
    public const MAX_QUANTITY_PER_LINE = 10;
    public const MAX_LINES = 30;
    private const SESSION_KEY = 'cart';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
        private readonly ShippingCostCalculator $shipping,
    ) {
    }

    /**
     * Ajoute (cumule) une quantité ; renvoie la quantité effective de la ligne.
     *
     * @throws CartException
     */
    public function add(Product $product, int $quantity = 1): int
    {
        if ($quantity < 1) {
            throw new CartException('La quantité doit être d\'au moins 1.', 'error.cart.quantity_min');
        }
        $this->assertAvailable($product);

        $key = $product->getId()->toRfc4122();
        $quantities = $this->read();
        if (!isset($quantities[$key]) && \count($quantities) >= self::MAX_LINES) {
            throw new CartException(\sprintf('Votre panier est plein (%d articles différents au maximum).', self::MAX_LINES), 'error.cart.full', ['max' => self::MAX_LINES]);
        }

        $effective = min(($quantities[$key] ?? 0) + $quantity, $this->maxFor($product));
        $quantities[$key] = $effective;
        $this->write($quantities);

        return $effective;
    }

    /**
     * Fixe la quantité ; <= 0 retire la ligne. Renvoie la quantité effective (0 si retirée).
     *
     * @throws CartException
     */
    public function setQuantity(string $productId, int $quantity): int
    {
        if (!Uuid::isValid($productId)) {
            throw new CartException('Produit inconnu.', 'error.cart.unknown_product');
        }
        $key = Uuid::fromString($productId)->toRfc4122();

        if ($quantity <= 0) {
            $this->remove($key);

            return 0;
        }

        $quantities = $this->read();
        if (!isset($quantities[$key])) {
            throw new CartException('Ce produit n\'est pas dans votre panier.', 'error.cart.not_in_cart');
        }

        $product = $this->products->findActiveByIds([Uuid::fromString($key)])[$key] ?? null;
        if (null === $product) {
            $this->remove($key);
            throw new CartException('Ce produit n\'est plus disponible.', 'error.cart.no_longer_available');
        }
        $this->assertAvailable($product);

        $quantities[$key] = min($quantity, $this->maxFor($product));
        $this->write($quantities);

        return $quantities[$key];
    }

    public function remove(string $productId): void
    {
        if (!Uuid::isValid($productId)) {
            return;
        }
        $key = Uuid::fromString($productId)->toRfc4122();
        $quantities = $this->read();
        if (isset($quantities[$key])) {
            unset($quantities[$key]);
            $this->write($quantities);
        }
    }

    public function clear(): void
    {
        $session = $this->session();
        if (null !== $session && $session->has(self::SESSION_KEY)) {
            $session->remove(self::SESSION_KEY);
        }
    }

    /** Nombre d'articles (somme des quantités), sans requête SQL. */
    public function itemCount(): int
    {
        return array_sum($this->read());
    }

    public function isEmpty(): bool
    {
        return [] === $this->read();
    }

    /** @return array<string, int> */
    public function getQuantities(): array
    {
        return $this->read();
    }

    /**
     * Charge les produits (1 requête), purge/normalise le panier en session et calcule les montants.
     */
    public function getSummary(): CartSummary
    {
        $quantities = $this->read();
        if ([] === $quantities) {
            return new CartSummary([], 0, 0, ShippingQuote::none(), 0);
        }

        $found = $this->products->findActiveByIds(array_map(Uuid::fromString(...), array_keys($quantities)));

        // Produits existants mais inactifs : on les relit (1 requête) pour nommer la notice.
        $manquants = array_values(array_diff(array_keys($quantities), array_keys($found)));
        $inactifs = [];
        if ([] !== $manquants) {
            foreach ($this->products->findBy(['id' => array_map(Uuid::fromString(...), $manquants)]) as $produit) {
                $inactifs[$produit->getId()->toRfc4122()] = $produit;
            }
        }

        $lines = [];
        /** @var list<TranslatableMessage> $notices */
        $notices = [];
        $normalized = [];
        $itemCount = 0;
        $subtotal = 0;

        foreach ($quantities as $key => $quantity) {
            $product = $found[$key] ?? null;
            if (null === $product || $product->getStock() < 1) {
                $nom = ($product ?? $inactifs[$key] ?? null)?->getName();
                $notices[] = null !== $nom
                    ? new TranslatableMessage('notice.cart.removed_named', ['name' => $nom], 'messages')
                    : new TranslatableMessage('notice.cart.removed', [], 'messages');
                continue;
            }

            $max = $this->maxFor($product);
            if ($quantity > $max) {
                $notices[] = new TranslatableMessage('notice.cart.reduced', ['name' => $product->getName(), 'max' => $max], 'messages');
                $quantity = $max;
            }

            $lineTotal = $product->getPriceInCents() * $quantity;
            $lines[] = new CartLine($product, $quantity, $product->getPriceInCents(), $lineTotal, $max);
            $normalized[$key] = $quantity;
            $itemCount += $quantity;
            $subtotal += $lineTotal;
        }

        if ($normalized !== $quantities) {
            $this->write($normalized);
        }

        if ([] === $lines) {
            return new CartSummary([], 0, 0, ShippingQuote::none(), 0, $notices);
        }

        $shipping = $this->shipping->quote($subtotal);

        return new CartSummary($lines, $itemCount, $subtotal, $shipping, $subtotal + $shipping->feeInCents, $notices);
    }

    private function assertAvailable(Product $product): void
    {
        if (!$product->isActive() || $product->getStock() < 1) {
            throw new CartException(\sprintf('« %s » n\'est pas disponible actuellement.', $product->getName()), 'error.cart.unavailable', ['name' => $product->getName()]);
        }
    }

    private function maxFor(Product $product): int
    {
        return min(self::MAX_QUANTITY_PER_LINE, $product->getStock());
    }

    /** Lecture sans démarrer de session pour un visiteur qui n'a rien fait. */
    private function session(): ?SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession()) {
            return null;
        }
        $session = $request->getSession();
        if (!$request->hasPreviousSession() && !$session->isStarted()) {
            return null;
        }

        return $session;
    }

    /** @return array<string, int> */
    private function read(): array
    {
        $session = $this->session();
        if (null === $session) {
            return [];
        }

        $raw = $session->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return [];
        }

        $quantities = [];
        foreach ($raw as $key => $quantity) {
            if (\is_string($key) && Uuid::isValid($key) && \is_int($quantity) && $quantity > 0) {
                $quantities[$key] = $quantity;
            }
        }

        return $quantities;
    }

    /** @param array<string, int> $quantities */
    private function write(array $quantities): void
    {
        $session = $this->requestStack->getSession();
        if ([] === $quantities) {
            $session->remove(self::SESSION_KEY);

            return;
        }
        $session->set(self::SESSION_KEY, $quantities);
    }
}
