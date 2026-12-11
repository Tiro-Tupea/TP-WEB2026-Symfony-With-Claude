<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Enum\VatRate;
use App\Form\Admin\StockAdjustmentType;
use App\Repository\ProductRepository;
use App\Service\Admin\DeletionPolicy;
use App\Service\Admin\StockAdjuster;
use App\Service\Admin\StockAdjustmentException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * @extends AbstractCrudController<Product>
 */
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ProductCrudController extends AbstractCrudController
{
    use GuardedDeletionTrait;

    public function __construct(
        private readonly DeletionPolicy $deletionPolicy,
        private readonly ProductRepository $products,
        private readonly StockAdjuster $stockAdjuster,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Produit')
            ->setEntityLabelInPlural('Produits')
            ->setSearchFields(['name', 'description'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $stock = Action::new('stock', 'Ajuster le stock', 'fa fa-boxes-stacked')
            ->linkToRoute('admin_product_stock', static fn (Product $product): array => ['entityId' => $product->getId()->toRfc4122()]);

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $stock)
            ->add(Crud::PAGE_DETAIL, $stock);
    }

    public function configureFields(string $pageName): iterable
    {
        $vatChoices = [];
        foreach (VatRate::cases() as $rate) {
            $vatChoices[$rate->label()] = $rate;
        }

        yield ImageField::new('imageFilename', 'Image')->setBasePath('uploads/products')->onlyOnIndex();
        yield ImageField::new('imageFilename', 'Image')->setBasePath('uploads/products')->onlyOnDetail();
        yield TextField::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions(['allow_delete' => false, 'download_uri' => false, 'image_uri' => false])
            ->onlyOnForms();
        yield TextField::new('name', 'Nom');
        yield AssociationField::new('category', 'Catégorie');
        yield AssociationField::new('brand', 'Marque')->setRequired(false);
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield MoneyField::new('priceInCents', 'Prix TTC')
            ->setCurrency('EUR')
            ->setStoredAsCents()
            ->setNumDecimals(2)
            ->setFormTypeOption('input', 'integer');
        yield ChoiceField::new('vatRate', 'TVA')->setChoices($vatChoices)->hideOnIndex();
        // Stock : saisi à la création seulement ; ensuite uniquement par ajustement relatif (action « Ajuster le stock »).
        yield IntegerField::new('stock', 'Stock')->hideOnForm();
        yield IntegerField::new('stock', 'Stock initial')->onlyWhenCreating();
        yield BooleanField::new('isActive', 'Actif');
    }

    #[AdminRoute(path: '/{entityId}/stock', name: 'stock', options: ['methods' => ['GET', 'POST'], 'requirements' => ['entityId' => Requirement::UUID]])]
    public function stock(Request $request, string $entityId): Response
    {
        $product = $this->products->find(Uuid::fromString($entityId));
        if (!$product instanceof Product) {
            throw new NotFoundHttpException('Produit introuvable.');
        }

        $form = $this->createForm(StockAdjustmentType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Après un échec, l'EntityManager est fermé : on ne touche plus à Doctrine, seulement flash + redirection.
            /** @var \App\Dto\Admin\StockAdjustmentData $data */
            $data = $form->getData();
            \assert(null !== $data->delta);
            try {
                $updated = $this->stockAdjuster->adjust($product->getId(), $data->delta);
                $this->addFlash('success', \sprintf('Stock de « %s » mis à jour : %d.', $updated->getName(), $updated->getStock()));
            } catch (StockAdjustmentException $e) {
                $this->addFlash('danger', $e->getMessage());
            }

            return $this->redirect(
                $this->container->get(AdminUrlGeneratorInterface::class)
                    ->setController(self::class)
                    ->setAction(Action::DETAIL)
                    ->setEntityId($entityId)
                    ->generateUrl(),
            );
        }

        return $this->render('admin/product_stock.html.twig', [
            'product' => $product,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
