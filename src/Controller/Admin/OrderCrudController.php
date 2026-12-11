<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Service\Admin\AdminOrderTransitioner;
use App\Service\Admin\AdminOrderTransitionException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Commandes : consultation et transitions de workflow (liste blanche ship, cancel, refund) uniquement.
 * Aucune création, édition ni suppression ; le statut n'est jamais éditable.
 */
/**
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class OrderCrudController extends AbstractCrudController
{
    public const CSRF_TOKEN_ID = 'admin-order-transition';

    private const TRANSITION_LABELS = [
        'ship' => ['Marquer comme expédiée', 'fa fa-truck', 'Confirmer l\'expédition ? Un email sera envoyé au client.'],
        'cancel' => ['Annuler la commande', 'fa fa-ban', 'Confirmer l\'annulation de la commande ?'],
        'refund' => ['Rembourser', 'fa fa-rotate-left', 'Confirmer le remboursement ? Le stock n\'est pas remis automatiquement.'],
    ];

    public function __construct(
        private readonly AdminOrderTransitioner $transitioner,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commande')
            ->setEntityLabelInPlural('Commandes')
            ->setSearchFields(['reference', 'customerEmail', 'customerLastName'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);

        foreach (AdminOrderTransitioner::TRANSITIONS as $transition) {
            [$label, $icon, $confirmation] = self::TRANSITION_LABELS[$transition];
            $action = Action::new($transition, $label, $icon)
                ->linkToRoute('admin_order_transition', static fn (Order $order): array => [
                    'entityId' => $order->getId()->toRfc4122(),
                    'transition' => $transition,
                ])
                ->setTemplatePath('admin/order_transition_action.html.twig')
                ->setHtmlAttributes(['data-confirmation' => $confirmation])
                ->displayIf(fn (Order $order): bool => $this->orderProcess->can($order, $transition));
            $actions->add(Crud::PAGE_DETAIL, $action);
        }

        return $actions;
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('reference', 'Référence');
        $statusChoices = [];
        foreach (OrderStatus::cases() as $status) {
            $statusChoices[$status->label()] = $status;
        }
        yield ChoiceField::new('status', 'Statut')->setChoices($statusChoices)->renderAsBadges();
        yield DateTimeField::new('createdAt', 'Passée le');
        yield TextField::new('customerLastName', 'Nom du client')->hideOnIndex();
        yield TextField::new('customerFirstName', 'Prénom du client')->hideOnIndex();
        yield EmailField::new('customerEmail', 'Email du client');
        yield MoneyField::new('totalInCents', 'Total TTC')->setCurrency('EUR')->setStoredAsCents()->setNumDecimals(2);

        yield Field::new('shippingAddress', 'Adresse de livraison')
            ->setTemplatePath('admin/field/order_address.html.twig')
            ->onlyOnDetail();
        yield Field::new('items', 'Lignes de commande (snapshot)')
            ->setTemplatePath('admin/field/order_items.html.twig')
            ->onlyOnDetail();
        yield MoneyField::new('subtotalInCents', 'Sous-total TTC')->setCurrency('EUR')->setStoredAsCents()->setNumDecimals(2)->onlyOnDetail();
        yield MoneyField::new('shippingInCents', 'Frais de port TTC')->setCurrency('EUR')->setStoredAsCents()->setNumDecimals(2)->onlyOnDetail();
        yield MoneyField::new('totalExclTaxInCents', 'Total HT')->setCurrency('EUR')->setStoredAsCents()->setNumDecimals(2)->onlyOnDetail();
        yield MoneyField::new('totalTaxInCents', 'dont TVA')->setCurrency('EUR')->setStoredAsCents()->setNumDecimals(2)->onlyOnDetail();
        yield DateTimeField::new('updatedAt', 'Mise à jour le')->onlyOnDetail();
    }

    #[AdminRoute(path: '/{entityId}/transition/{transition}', name: 'transition', options: ['methods' => ['POST'], 'requirements' => ['entityId' => Requirement::UUID, 'transition' => 'ship|cancel|refund']])]
    public function transition(Request $request, string $entityId, string $transition): Response
    {
        $detailUrl = $this->container->get(AdminUrlGeneratorInterface::class)
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId($entityId)
            ->generateUrl();

        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');

            return $this->redirect($detailUrl);
        }

        // Après une exception, l'EntityManager est fermé : on ne touche plus à Doctrine (flash + redirection seulement).
        try {
            $order = $this->transitioner->apply(Uuid::fromString($entityId), $transition);
            $this->addFlash('success', \sprintf('Commande %s : transition « %s » appliquée (statut : %s).', $order->getReference(), $transition, $order->getStatus()->label()));
        } catch (AdminOrderTransitionException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($detailUrl);
    }
}
