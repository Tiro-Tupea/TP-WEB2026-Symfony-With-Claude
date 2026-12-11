<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\Admin\AdminUserGuard;
use App\Service\Admin\DeletionPolicy;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Comptes : pas de création (inscription publique), aucun mot de passe manipulé.
 */
/**
 * @extends AbstractCrudController<User>
 */
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class UserCrudController extends AbstractCrudController
{
    use GuardedDeletionTrait;

    public function __construct(
        private readonly DeletionPolicy $deletionPolicy,
        private readonly AdminUserGuard $userGuard,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setSearchFields(['email', 'firstName', 'lastName'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        $edited = $this->getContext()?->getEntity()->getInstance();
        $isSelf = $edited instanceof User && $this->userGuard->isSelf($edited, $this->getUser() instanceof User ? $this->getUser() : null);

        yield EmailField::new('email', 'Email')->setFormTypeOption('disabled', true);
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield ChoiceField::new('roles', 'Rôles')
            ->setChoices(['Administrateur' => 'ROLE_ADMIN'])
            ->allowMultipleChoices()
            ->renderExpanded()
            ->setRequired(false)
            // Un champ désactivé n'est pas soumis : l'admin ne peut pas se retirer son propre rôle.
            ->setFormTypeOption('disabled', $isSelf);
        yield DateTimeField::new('createdAt', 'Inscrit le')->hideOnForm();
    }

    /**
     * @param User $entityInstance
     */
    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $actor = $this->getUser();
        try {
            $this->userGuard->assertCanUpdate($entityInstance, $actor instanceof User ? $actor : null);
        } catch (\DomainException $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        }

        // Contrôle « dernier administrateur » et écriture dans la même transaction, lignes admin verrouillées.
        try {
            $entityManager->wrapInTransaction(function () use ($entityManager, $entityInstance): void {
                $this->userGuard->assertAdminRemains($entityInstance, \in_array('ROLE_ADMIN', $entityInstance->getRoles(), true));
                parent::updateEntity($entityManager, $entityInstance);
            });
        } catch (\DomainException $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        }
    }

    /**
     * @param User $entityInstance
     */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        try {
            $entityManager->wrapInTransaction(function () use ($entityManager, $entityInstance): void {
                $this->userGuard->assertAdminRemains($entityInstance, false);
                parent::deleteEntity($entityManager, $entityInstance);
            });
        } catch (\DomainException $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        }
    }
}
