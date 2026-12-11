<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\GuestOrderAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Qui peut consulter une commande (ORDER_VIEW) : un admin, son client, ou la session qui l'a passée.
 * Qui peut la payer ou l'annuler (ORDER_PAY) : son client ou la session qui l'a passée (pas l'admin
 * en tant que tel), et seulement tant qu'elle est en attente de paiement.
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';
    public const PAY = 'ORDER_PAY';

    public function __construct(
        private readonly GuestOrderAccess $guestAccess,
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (self::PAY === $attribute) {
            if (OrderStatus::PendingPayment !== $subject->getStatus()) {
                return false;
            }
            if ($user instanceof User && $subject->getCustomer()?->getId()->equals($user->getId())) {
                return true;
            }

            return $this->guestAccess->isGranted($subject);
        }

        if ($user instanceof User) {
            // Un admin connecté seulement par remember-me suit les règles d'un client ordinaire.
            if (\in_array('ROLE_ADMIN', $user->getRoles(), true) && $this->accessDecisionManager->decide($token, ['IS_AUTHENTICATED_FULLY'])) {
                return true;
            }
            if ($subject->getCustomer()?->getId()->equals($user->getId())) {
                return true;
            }
        }

        return $this->guestAccess->isGranted($subject);
    }
}
