# Intégration du design au front public

- **Date** : 2026-12-14 10:41
- **Branche** : features/15-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Inventaire de `design/`, questions à l'utilisateur (nom, polices, licence des images), orchestration, fiche et mémoire |
| architecte | opus (Opus 5.5) | Analyse du design et du front existant, support WebP de gd vérifié, ADR 0005 (plan en lots, contrat de balisage, tests à écrire) |
| dev-symfony | sonnet (Sonnet 5.5) | Lots 0 à 6 : ressources copiées, CSS réécrite, en-tête/héros/cartes, recherche et tri côté serveur, filtre Liip `product_card`, images `.webp` dans `AppStory` ; 555 tests verts |
| testeur | sonnet (Sonnet 5.5) | 42 tests ajoutés (unitaires, repository, fonctionnels catalogue et layout, Liip, fixtures) ; aucun bug détecté |
| verificateur | haiku (Haiku 5.5) | Lints, PHPStan, PHP-CS-Fixer, PHPUnit : OK (597 tests) |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0005-integration-design.md` — créé
- `.claude/MEMORY.md` — modifié
- `assets/styles/app.css` — modifié
- `assets/images/hero.webp` — créé
- `assets/images/favicon.png` — créé
- `public/uploads/products/demo/flutes-traversieres.webp` — créé
- `public/uploads/products/demo/clarinettes.webp` — créé
- `public/uploads/products/demo/saxophones.webp` — créé
- `public/uploads/products/demo/trompettes.webp` — créé
- `public/uploads/products/demo/tubas-euphoniums.webp` — créé
- `public/uploads/products/demo/tuba.webp` — créé
- `templates/_partials/icons.html.twig` — créé
- `templates/_partials/product_card.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/product/index.html.twig` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `src/Enum/CatalogueSort.php` — créé
- `src/Dto/CatalogueQuery.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/ProductController.php` — modifié
- `src/Story/AppStory.php` — modifié
- `tests/Unit/Dto/CatalogueQueryTest.php` — créé
- `tests/Integration/Repository/ProductRepositorySearchTest.php` — créé
- `tests/Integration/Story/AppStoryImagesTest.php` — créé
- `tests/Functional/Controller/CatalogueRechercheTest.php` — créé
- `tests/Functional/Controller/LayoutDesignTest.php` — créé
- `documentation-dev/2026-12-14_10-41_Integration-du-design.md` — créé

## Résumé des changements

- Design « Aperture Winds » (export Figma Make dans `design/`) repris comme référence dans la CSS AssetMapper : jetons de couleur, typographie système (Georgia + system-ui), en-tête, héros pleine largeur, cartes produit au rapport 1,4, puces de catégories, pied de page, lien d'évitement, `focus-visible`, `prefers-reduced-motion`.
- Aucun JS maison : `storefront.js` abandonné, panier toujours par composants Live, loupe = lien vers `/catalogue#recherche`.
- Catalogue : recherche `q` (produit, marque, catégorie, jokers échappés, insensible casse/accents) et tri `tri` (`CatalogueSort`) côté serveur ; valeur invalide → 404 ; pagination qui conserve les paramètres.
- Images : héros et favicon dans `assets/images/`, photos `.webp` pour 5 catégories + tuba, `.png` conservés, filtre Liip `product_card` 708×506.
- Pages produit, panier, checkout, commande, paiement, connexion, compte : restylées par la CSS seule, balisage et classes testées inchangés.
- Nom « Souffle & Anche » conservé ; emails et back-office hors périmètre ; aucune migration.

## Raison

Intégrer le design fourni par l'utilisateur en respectant les règles du projet (AssetMapper sans CDN ni framework, composants Live, montants en centimes via `|price`, français) sans casser les tests existants.

## Vérification

Verdict de `verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml`, PHPStan niveau 8, PHP-CS-Fixer, PHPUnit 597 tests / 2241 assertions verts. Rendu des pages panier/checkout/commande/paiement non encore contrôlé visuellement dans un navigateur.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire (intégration du design), Décisions (ADR 0005 par `architecte`, choix utilisateur), Points ouverts.

## Message de commit proposé

```
feat: intégration du design au front public (en-tête, héros, cartes, recherche et tri du catalogue)
```
