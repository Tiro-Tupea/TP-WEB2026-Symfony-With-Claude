<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Service\Admin\DashboardStats;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class DashboardController extends AbstractDashboardController
{
    public const FORM_CSRF_TOKEN_ID = 'admin-entity';

    public function __construct(private readonly DashboardStats $stats)
    {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'toShip' => $this->stats->countOrders(OrderStatus::Paid),
            'pendingPayment' => $this->stats->countOrders(OrderStatus::PendingPayment),
            'lowStockProducts' => $this->stats->lowStockProducts(),
            'lowStockThreshold' => $this->stats->getLowStockThreshold(),
            'latestOrders' => $this->stats->latestOrders(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Souffle &amp; Anche · Administration');
    }

    /**
     * Réglages hérités par tous les CrudControllers : jeton CSRF de session (et non le jeton sans état `submit`,
     * protégé seulement par Origin/Referer) sur les formulaires de création et d'édition.
     */
    public function configureCrud(): Crud
    {
        return Crud::new()->setFormOptions(['csrf_token_id' => self::FORM_CSRF_TOKEN_ID]);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-gauge');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(ProductCrudController::class, 'Produits', 'fa fa-guitar');
        yield MenuItem::linkTo(CategoryCrudController::class, 'Catégories', 'fa fa-tags');
        yield MenuItem::linkTo(BrandCrudController::class, 'Marques', 'fa fa-industry');

        yield MenuItem::section('Ventes');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes', 'fa fa-receipt');

        yield MenuItem::section('Clients');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Retour au site', 'fa fa-arrow-left', 'app_home');
    }
}
