# Installation des bundles (étape 3 de PLAN.md)

- **Date** : 2026-12-10 13:34
- **Branche** : features/05-bundle

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Constat que les étapes 1-2 n'étaient pas sur la branche (fusion `--ff-only` de `featutes/04-symfony` faite par l'utilisateur), orchestration, correction `strict_types`, rédaction de la fiche et de la mémoire |
| dev-symfony | sonnet | Installation des bundles dans le conteneur `php` et configuration minimale de Vich / Liip — OK |
| verificateur | haiku | 1er passage : KO (`declare(strict_types=1);` absent de 2 fichiers générés par les recettes) |
| verificateur | haiku | 2e passage après correction : OK |

**Échecs et reprises** : 1er passage de `verificateur` en KO (fichiers `AppFixtures.php` et `AppStory.php` générés par les recettes sans `strict_types`). Correction triviale faite par la session principale, qui l'a aussi appliquée à `tests/bootstrap.php` (fichier de l'étape 2), puis `verificateur` relancé : OK.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `.gitignore` — modifié
- `tests/bootstrap.php` — modifié
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/packages/twig_component.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `public/uploads/products/.gitkeep` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Paquets installés (dans le conteneur `php`) : `vich/uploader-bundle` 3.0.0, `liip/imagine-bundle` 2.19.0, `easycorp/easyadmin-bundle` 5.10.4, `symfony/ux-twig-component` 3.8.0, `symfony/ux-live-component` 3.8.1, `symfony/workflow` 7.4.26 ; en dev : `doctrine/doctrine-fixtures-bundle` 4.3.1, `zenstruck/foundry` 2.17.1. `symfony/ux-turbo` 3.8.0 était déjà présent ; `symfony/uid` 7.4.26 est arrivé en dépendance.
- Les recettes contrib de Vich et Liip ont été ignorées en mode non interactif : enregistrement des bundles et configuration faits à la main.
- Vich : mapping `products` → `public/uploads/products`, préfixe `/uploads/products`, `SmartUniqueNamer`, suppression du fichier à la mise à jour et à la suppression.
- Liip : driver `gd` (imagick absent du conteneur), filtre `product_thumbnail` 300×300 `outbound`, qualité 85 ; routes importées.
- `.gitignore` : contenu de `public/uploads/products/` ignoré, sauf le `.gitkeep`.
- `workflow.yaml` vide (le workflow `order_process` viendra à l'étape 9) ; aucune entité ni CRUD.
- Ajout de `declare(strict_types=1);` dans les fichiers générés.

## Raison

Étape 3 de `PLAN.md` : disposer de toute la stack de bundles (images, back-office, UX, workflow, données de démo) avant la modélisation métier (étape 4).

## Vérification

`verificateur` : OK (2e passage). `cache:clear`, `lint:container`, `lint:twig`, `lint:yaml` (32 fichiers) au vert, `composer validate` OK, routes Liip et Live présentes. PHPUnit : « No tests executed » (aucun test à ce stade). `http://localhost:8000` répond 404 (aucune route `/` encore), ce qui est attendu.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (installation des bundles cochée), « Décisions » (driver `gd` pour Liip).

## Message de commit proposé

```
feat: installation des bundles (Vich, Liip, EasyAdmin 5, UX, Workflow, Foundry) et configuration minimale
```
