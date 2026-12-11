<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Security\GuestOrderAccess;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * À la connexion, l'accès de session aux commandes passées en invité est oublié : sans cela, quelqu'un
 * se connectant sur un poste partagé hériterait des commandes (adresse, email) du visiteur précédent.
 */
final class ClearGuestOrderAccessSubscriber
{
    public function __construct(private readonly GuestOrderAccess $guestAccess)
    {
    }

    #[AsEventListener(event: LoginSuccessEvent::class)]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $this->guestAccess->clear();
    }
}
