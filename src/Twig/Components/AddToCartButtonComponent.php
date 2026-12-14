<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Service\CartException;
use App\Service\CartService;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public Product $product;

    #[LiveProp(writable: true)]
    public int $quantity = 1;

    public ?string $feedback = null;

    public bool $success = false;

    public function isAvailable(): bool
    {
        return $this->product->isActive() && $this->product->getStock() > 0;
    }

    public function getMaxQuantity(): int
    {
        return max(1, min(CartService::MAX_QUANTITY_PER_LINE, $this->product->getStock()));
    }

    #[LiveAction]
    public function add(CartService $cart, TranslatorInterface $translator): void
    {
        $requested = max(1, $this->quantity);

        try {
            $effective = $cart->add($this->product, $requested);
            $this->success = true;
            $this->feedback = $effective < $requested
                ? $translator->trans('feedback.cart.added_capped', ['max' => $effective])
                : $translator->trans('feedback.cart.added');
        } catch (CartException $e) {
            $this->success = false;
            $this->feedback = $e->trans($translator);
        }

        $this->quantity = 1;
        $this->emit('cart:updated');
    }
}
