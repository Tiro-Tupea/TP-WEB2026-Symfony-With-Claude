# Catalogue (front public) — étape 6

- **Date** : 2026-12-10 17:15
- **Branche** : featurs/08-front

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, correction du bug de `PriceExtension`, rédaction de la fiche et de la mémoire |
| dev-symfony | sonnet | Layout, accueil, catalogue paginé et filtrable, page détail UUID, filtre Liip `product_detail`, filtre Twig `price` ; contrôles curl OK |
| testeur | sonnet | Tests unitaires, fonctionnels et d'intégration ; bloqué par l'absence de droits sur `app_test` ; bug de `PriceExtension` signalé |
| devops | sonnet | Script d'init MariaDB `app_test` + droits, monté dans `database` |
| verificateur | haiku | ÉCHEC : 6 erreurs dans les tests (ordre noyau/factories, `_real()`) |
| testeur | sonnet | Correction des deux fichiers de test ; 21 tests verts |
| verificateur | haiku | OK |

**Échecs et reprises** :
- `testeur` n'a pas pu exécuter les tests fonctionnels : `app` sans droits sur `app_test`. Le `GRANT` (compte root) a été refusé par le classifieur de permissions. L'humain l'a exécuté à la main ; `devops` l'a rendu reproductible pour un volume neuf.
- Bug de production trouvé par `testeur` : `PriceExtension` corrompait le séparateur de milliers (`strrev` sur l'espace fine UTF-8, montants ≥ 1 000 €). Corrigé par la session principale.
- Premier `verificateur` en ÉCHEC (erreurs dans les tests). Renvoyé à `testeur`, puis `verificateur` OK.

## Fichier(s) modifié(s)

- `src/Dto/CatalogueQuery.php` — créé
- `src/Dto/ProductPage.php` — créé
- `src/Controller/HomeController.php` — créé
- `src/Controller/ProductController.php` — créé
- `src/Twig/PriceExtension.php` — créé
- `src/Twig/CategoryNavExtension.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/CategoryRepository.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/home/index.html.twig` — créé
- `templates/product/index.html.twig` — créé
- `templates/product/show.html.twig` — créé
- `templates/_partials/product_card.html.twig` — créé
- `assets/styles/app.css` — modifié
- `assets/app.js` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `tests/Unit/Twig/PriceExtensionTest.php` — créé
- `tests/Functional/Controller/CatalogueTest.php` — créé
- `tests/Integration/Repository/ProductRepositoryTest.php` — créé
- `docker/mariadb/init/01-test-database.sql` — créé
- `compose.yaml` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié (étape 6 cochée)
- `documentation-dev/2026-12-10_17-15_Catalogue-front-public-etape-6.md` — créé

## Résumé des changements

- Boutique « Souffle & Anche » : layout Twig (fr, navigation par catégories, pied de page), CSS maison responsive via AssetMapper, bloc FrankenPHP supprimé.
- Accueil `/` : présentation, catégories, 8 derniers produits actifs.
- Catalogue `/catalogue` : produits actifs, 12 par page (`Paginator` Doctrine), filtre `?categorie=<slug>`. DTO `CatalogueQuery` en `#[MapQueryString]` validé : `page=0` ou un slug inconnu donnent une 404.
- Détail `/catalogue/{uuid}` : `#[MapEntity]`, requirement UUID, 404 si inactif. Prix TTC, taux de TVA, disponibilité sans stock exact (rupture / dernières pièces ≤ 3 / en stock).
- Miniatures Liip : `product_thumbnail` (cartes) et nouveau `product_detail` (800×800 inset) ; repli « Pas d'image ».
- Filtre Twig `|price` : centimes → « 1 234,56 € » en arithmétique entière (espace fine insécable, sans float).
- Tests : `PriceExtension`, 10 scénarios fonctionnels du catalogue, intégration `ProductRepository`.
- Base `app_test` : script d'init MariaDB pour les volumes neufs.

## Raison

Étape 6 du `PLAN.md` : catalogue public avec URL UUID, miniatures LiipImagine et contrôleurs maigres (logique dans les repositories, entrées validées par DTO).

## Vérification

`verificateur` : **OK**. `lint:container`, `lint:twig` (5 fichiers) et `lint:yaml` (32 fichiers) OK ; PHPUnit : 21 tests, 43 assertions, tous verts.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions, Points ouverts.

## Message de commit proposé

```
feat: catalogue public (accueil, liste paginée, détail UUID, miniatures Liip, filtre |price) et tests

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
