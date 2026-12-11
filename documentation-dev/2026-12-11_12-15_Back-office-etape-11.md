# Back-office EasyAdmin (étape 11)

- **Date** : 2026-12-11 12:15
- **Branche** : features/13-backoff

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, questions produit à l'utilisateur, rédaction de la fiche, mise à jour de `MEMORY.md` |
| architecte | opus | Conception, ADR 0004 (plan d'implémentation, cas de test), découverte du risque Vich sur les snapshots `OrderItem.productImage` |
| architecte | opus | Intégration des 4 choix utilisateur dans l'ADR 0004 et `MEMORY.md` (§ 9-11) |
| dev-symfony | sonnet | Implémentation du back-office, email d'expédition, locale `fr`, activation des 3 tests `/admin` ; bug `DeletionPolicy` (comptage toujours 0) corrigé ; 305 tests verts |
| testeur | sonnet | 128 tests fonctionnels/intégration du back-office (305 → 433), aucun bug de production |
| auditeur-securite | opus | Audit : 0 critique / haute / moyenne, 5 basses (B1-B5), 6 informations |
| dev-symfony | sonnet | Correctifs B1-B5 + tests de non-régression (447 tests verts) |
| verificateur | haiku | Lints, schéma, PHPUnit, `strict_types` : OK |

**Échecs et reprises** : un test de `testeur` (`testAjustementSansJetonCsrfValideEstRefuse`) a échoué une fois pendant la modification parallèle de `StockAdjustmentType` par `dev-symfony` ; vert une fois rejoué, puis dans la vérification finale.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0004-back-office.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/vich_uploader.yaml` — modifié
- `config/services.yaml` — modifié
- `src/Entity/Product.php` — modifié
- `src/Controller/Admin/DashboardController.php` — créé
- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/CategoryCrudController.php` — créé
- `src/Controller/Admin/BrandCrudController.php` — créé
- `src/Controller/Admin/UserCrudController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Controller/Admin/GuardedDeletionTrait.php` — créé
- `src/Service/Admin/AdminOrderTransitioner.php` — créé
- `src/Service/Admin/AdminOrderTransitionException.php` — créé
- `src/Service/Admin/StockAdjuster.php` — créé
- `src/Service/Admin/StockAdjustmentException.php` — créé
- `src/Service/Admin/DeletionPolicy.php` — créé
- `src/Service/Admin/AdminUserGuard.php` — créé
- `src/Service/Admin/DashboardStats.php` — créé
- `src/Dto/Admin/StockAdjustmentData.php` — créé
- `src/Form/Admin/StockAdjustmentType.php` — créé
- `src/EventSubscriber/OrderShippedSubscriber.php` — créé
- `templates/base.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `templates/admin/dashboard.html.twig` — créé
- `templates/admin/product_stock.html.twig` — créé
- `templates/admin/order_transition_action.html.twig` — créé
- `templates/admin/field/order_items.html.twig` — créé
- `templates/admin/field/order_address.html.twig` — créé
- `templates/emails/order_shipped.html.twig` — créé
- `templates/emails/order_shipped.txt.twig` — créé
- `translations/security.fr.yaml` — créé
- `tests/Functional/Controller/AuthentificationTest.php` — modifié
- `tests/Functional/Admin/AccesAdminTest.php` — créé
- `tests/Functional/Admin/ProduitAdminTest.php` — créé
- `tests/Functional/Admin/CommandeAdminTest.php` — créé
- `tests/Functional/Admin/SuppressionCatalogueAdminTest.php` — créé
- `tests/Functional/Admin/UtilisateurAdminTest.php` — créé
- `tests/Functional/Admin/TableauDeBordAdminTest.php` — créé
- `tests/Functional/Admin/LocaleFrancaiseTest.php` — créé
- `tests/Functional/Admin/CorrectifsAuditEtape11Test.php` — créé
- `tests/Integration/Admin/ArchitectureAdminTest.php` — créé
- `tests/Integration/Admin/StockAdjusterTest.php` — créé
- `tests/Integration/Admin/DeletionPolicyTest.php` — créé
- `tests/Integration/Admin/AdminOrderTransitionerTest.php` — créé
- `tests/Integration/Admin/DashboardStatsTest.php` — créé
- `tests/Integration/Admin/CorrectifsAuditEtape11Test.php` — créé

## Résumé des changements

- Back-office EasyAdmin 5 sous `/admin` : tableau de bord (commandes payées / en attente, stock bas, dernières commandes), CRUD Produits, Catégories, Marques, Commandes (consultation seule), Utilisateurs ; `#[IsGranted]` ROLE_ADMIN + `IS_AUTHENTICATED_FULLY` sur chaque contrôleur, `batchDelete` désactivé ; lien « Back-office » dans l'en-tête pour un admin.
- Commandes : transitions `ship` / `cancel` / `refund` seulement (jamais `pay` ni `submit`), en POST + CSRF de session, affichées si `can()`, via `AdminOrderTransitioner` (verrou pessimiste) ; remboursement sans remise en stock.
- Produits : prix en euros stocké en centimes entiers, stock saisi à la création puis « Ajuster le stock » relatif sous verrou (pas de *lost update*), images jamais supprimées du disque (snapshots de commande et `demo/` préservés).
- Suppressions refusées (flash) : produit commandé, catégorie/marque utilisée, son propre compte, dernier admin. Utilisateurs : pas de création ni de mot de passe, email en lecture seule, pas d'auto-rétrogradation.
- Email d'expédition au client (`completed.ship`), envoyé après le commit, lien de suivi signé pour un invité.
- Locale par défaut `fr` ; messages de connexion via le domaine `security`.
- Correctifs d'audit : B1 dernier admin sous verrou `FOR UPDATE` (`JSON_CONTAINS`), B2 jetons CSRF de session `admin-entity` / `admin-stock`, B3 images ≤ 4000×4000, B4 prix ≤ 10 000 000 centimes et stock ≤ 100 000, B5 email d'expédition après commit, échec SMTP journalisé sans bloquer l'expédition.
- Aucune migration.

## Raison

Étape 11 du plan : back-office réservé aux administrateurs, en respectant le workflow `order_process`, l'immuabilité des snapshots et les points ouverts de l'audit précédent (I4, Vich). Choix produit de l'utilisateur : pas de remise en stock au remboursement, pas de paiement manuel, email à l'expédition, locale `fr`.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml` (config, translations), `doctrine:schema:validate` et `schema:update --dump-sql` vides, PHPUnit 447 tests / 1584 assertions, 0 skip ; `strict_types` partout ; aucun fichier de test résiduel dans `public/uploads/products/`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions » (architecte + correctifs d'audit), « Points ouverts » (points résolus retirés, nouveaux ajoutés).

## Message de commit proposé

```
feat: back-office EasyAdmin, email d'expédition et locale fr (étape 11)

- Tableau de bord, CRUD produits/catégories/marques/utilisateurs, commandes
  en consultation avec transitions ship/cancel/refund (POST + CSRF, verrou)
- Ajustement relatif du stock sous verrou, images Vich jamais supprimées
- Suppressions gardées (produit commandé, catégorie/marque utilisée,
  dernier admin), pas d'auto-rétrogradation
- Email d'expédition après commit, locale fr, messages de connexion traduits
- Correctifs d'audit B1-B5, ADR 0004, 142 nouveaux tests (447 verts)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
