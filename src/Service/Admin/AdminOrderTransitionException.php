<?php

declare(strict_types=1);

namespace App\Service\Admin;

/**
 * Transition de commande refusée depuis le back-office (hors liste blanche, ou impossible dans l'état actuel).
 */
final class AdminOrderTransitionException extends \DomainException
{
}
