<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\Cart\CartSummary;
use App\Service\CartException;
use App\Service\CartService;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    public ?string $error = null;

    private ?CartSummary $summary = null;

    public function __construct(private readonly CartService $cart, private readonly TranslatorInterface $translator)
    {
    }

    /** Calculé une seule fois par rendu (`computed.summary`). */
    public function getSummary(): CartSummary
    {
        return $this->summary ??= $this->cart->getSummary();
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $productId): void
    {
        $this->change($productId, 1);
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $productId): void
    {
        $this->change($productId, -1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $productId): void
    {
        $this->cart->remove($productId);
        $this->done();
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->cart->clear();
        $this->done();
    }

    private function change(string $productId, int $delta): void
    {
        $current = $this->cart->getQuantities()[strtolower($productId)] ?? 0;

        try {
            $effective = $this->cart->setQuantity($productId, $current + $delta);
            if ($delta > 0 && $effective <= $current) {
                $this->error = $this->translator->trans('error.cart.quantity_capped', ['max' => $effective]);
            }
        } catch (CartException $e) {
            $this->error = $e->trans($this->translator);
        }

        $this->done();
    }

    private function done(): void
    {
        $this->summary = null;
        $this->emit('cart:updated');
    }
}
