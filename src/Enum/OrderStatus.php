<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * États possibles d'une commande (workflow `order_process`).
 */
enum OrderStatus: string implements TranslatableInterface
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * Libellé français pour Twig / EasyAdmin.
     */
    public function label(): string
    {
        return match ($this) {
            self::Cart => 'Panier',
            self::PendingPayment => 'En attente de paiement',
            self::Paid => 'Payée',
            self::Shipped => 'Expédiée',
            self::Cancelled => 'Annulée',
            self::Refunded => 'Remboursée',
        };
    }

    /**
     * Libellé traduit (domaine « messages », clé `enum.order_status.<valeur>`).
     */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.order_status.'.$this->value, [], 'messages', $locale);
    }
}
