<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogueQuery;
use App\Entity\Product;
use App\Enum\CatalogueSort;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly CategoryRepository $categories,
    ) {
    }

    #[Route('/catalogue', name: 'app_product_index', methods: ['GET'])]
    public function index(#[MapQueryString] CatalogueQuery $query = new CatalogueQuery()): Response
    {
        $category = null;
        if (null !== $query->categorie) {
            $category = $this->categories->findOneBy(['slug' => $query->categorie])
                ?? throw $this->createNotFoundException('Catégorie inconnue.');
        }

        return $this->render('product/index.html.twig', [
            'page' => $this->products->paginateActive($query->page, CatalogueQuery::PER_PAGE, $category, $query->searchTerm(), $query->tri),
            'category' => $category,
            'query' => $query,
            'categories' => $this->categories->findAllOrderedByName(),
            'sorts' => CatalogueSort::cases(),
        ]);
    }

    #[Route('/catalogue/{id}', name: 'app_product_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity] Product $product): Response
    {
        if (!$product->isActive()) {
            throw $this->createNotFoundException('Produit indisponible.');
        }

        return $this->render('product/show.html.twig', ['product' => $product]);
    }
}
