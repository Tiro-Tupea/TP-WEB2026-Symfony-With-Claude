<?php

declare(strict_types=1);

namespace App\Service\Checkout;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Le panier ne correspond plus à l'état du catalogue (produit retiré, stock insuffisant).
 * Les problèmes existent en français (journaux, {@see getMessages()}) et sous forme traduisible.
 */
final class CartChangedException extends \DomainException implements TranslatableInterface
{
    /**
     * @param list<string> $messages messages français (même ordre que $translatableMessages)
     * @param list<TranslatableMessage> $translatableMessages
     */
    public function __construct(private readonly array $messages, private readonly array $translatableMessages)
    {
        parent::__construct(implode(' ', $messages));
    }

    /** @return list<string> */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /** @return list<TranslatableMessage> */
    public function getTranslatableMessages(): array
    {
        return $this->translatableMessages;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return implode(' ', array_map(static fn (TranslatableMessage $m): string => $m->trans($translator, $locale), $this->translatableMessages));
    }
}
