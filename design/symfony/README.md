# Aperture Winds for Symfony

The Twig storefront uses plain, scoped CSS and vanilla JavaScript. It does not require React, Tailwind, an npm build, or changes to your main asset pipeline. The original Figma Make preview remains in `src/` as a visual reference.

## Install

1. Copy `symfony/templates/storefront/` to your Symfony project's `templates/storefront/`.
2. Copy `symfony/public/storefront/` to your project's `public/storefront/`, and `public/instruments/` from this repository to your project's `public/instruments/`.
3. Render `storefront/index.html.twig` from a Symfony controller. The template uses the standard `title`, `body`, `stylesheets`, and `javascripts` blocks of `base.html.twig` and the Twig `asset()` helper (`composer require symfony/asset` if needed).
4. If your layout already provides the storefront header/footer area, use the `_storefront.html.twig` partial directly in your page and include the CSS and deferred script in your own layout. The partial includes its own header, main, and footer; avoid nesting it inside another `<main>`.

For a quick demo, copy `symfony/example-products.json` to `var/storefront-products.json` in the Symfony project. In a controller that extends `AbstractController`:

```php
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/instruments', name: 'storefront_index', methods: ['GET'])]
public function index(): Response
{
    $file = $this->getParameter('kernel.project_dir') . '/var/storefront-products.json';
    $products = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

    return $this->render('storefront/index.html.twig', ['products' => $products]);
}
```

## Connect your catalog

Pass an iterable of view models from your controller, typically mapped from Doctrine entities. Each item needs `id` (unique), `name`, `category` (`woodwind` or `bass`), `detail`, `description`, `priceCents` (integer USD cents), and `imagePath` (path relative to `public/`). The order you pass becomes the Featured sort order. Localize the server and browser currency formatting together if you change currencies.

The product grid is server-rendered. Search, category filters and sorting operate on the items rendered on that page. For a paginated catalog, move those operations to your Symfony controller/repository so they cover the whole catalog. The bag is an in-memory demo with no checkout; replace it with your Symfony cart and validate prices, availability, and quantities server-side before accepting orders.

The stylesheet uses Google Fonts with local system fallbacks. If your policy does not allow remote font requests, remove the import or self-host and declare the fonts.
