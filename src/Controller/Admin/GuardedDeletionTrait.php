<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applique `DeletionPolicy` avant la suppression native d'EasyAdmin (refus = message flash + retour à la liste).
 * Le contrôleur doit exposer une propriété `$deletionPolicy` (`App\Service\Admin\DeletionPolicy`).
 */
trait GuardedDeletionTrait
{
    public function delete(AdminContext $context): KeyValueStore|Response
    {
        $entity = $context->getEntity()->getInstance();
        $actor = $this->getUser();
        $reason = null === $entity ? null : $this->deletionPolicy->refusalReason($entity, $actor instanceof User ? $actor : null);
        if (null !== $reason) {
            $this->addFlash('danger', $reason);

            return $this->redirect(
                $this->container->get(AdminUrlGeneratorInterface::class)
                    ->setController(static::class)
                    ->setAction(Action::INDEX)
                    ->unset(EA::ENTITY_ID)
                    ->generateUrl(),
            );
        }

        return parent::delete($context);
    }
}
