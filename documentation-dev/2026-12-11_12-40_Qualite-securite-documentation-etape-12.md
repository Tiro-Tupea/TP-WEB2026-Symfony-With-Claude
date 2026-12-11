# Qualité, sécurité et documentation (étape 12)

- **Date** : 2026-12-11 12:40
- **Branche** : features/14-Doc

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, questions à l'utilisateur (outillage, périmètre des correctifs, ports), recréation des conteneurs et contrôle des en-têtes, fiche, `MEMORY.md`, `PLAN.md` |
| auditeur-securite | opus | Audit complet : 0 critique, 2 hautes (H1 ports Docker sur le LAN + phpMyAdmin root ; H2 préprod en mode dev si mal configurée), 3 moyennes, 6 basses |
| testeur | sonnet | 66 tests (modèle `Vat`/`Order`/`OrderItem`/`Address`, mapping Doctrine, paiement multi-lignes) : 447 → 513, aucun bug |
| redacteur-docs | haiku | `docs/architecture/overview.md`, `docs/devops/docker-setup.md` créés ; `database-schema.md` et `README.md` mis à jour |
| architecte | opus | ADR 0004 aligné sur les correctifs d'audit de l'étape 11 (email après commit, B1-B4) |
| dev-symfony | sonnet | PHPStan niveau 8 sans baseline (148 erreurs corrigées, 6 ignores justifiés) + PHP-CS-Fixer (`@Symfony`, `@Symfony:risky`), 67 fichiers reformatés, `verificateur` et CLAUDE.md §3 mis à jour |
| devops | sonnet | H1 (ports 8080/8025/3306 en `127.0.0.1`, 8000 ouvert, plus d'auto-login root phpMyAdmin), M1 (en-têtes de sécurité nginx), B1 (`server_tokens off`, `expose_php = Off`) |
| dev-symfony | sonnet | M2 (règles de saisie noms/adresses, `InputRules`), B2 (`OrderVoter` admin `IS_AUTHENTICATED_FULLY`), B3 (`data_root` Liip), B4 (`UniqidNamer`, `detectCorrupted`), B5 (`LoginRateLimiter` 3 niveaux) : 548 tests |
| verificateur | haiku | Lints, PHPStan, CS, schéma, PHPUnit 548 / 2060 assertions, en-têtes HTTP : OK |

**Échecs et reprises** : aucun. Une régression attendue (2 tests d'upload supposant le nom d'origine) adaptée par `dev-symfony` lors du passage à `UniqidNamer`.

## Fichier(s) modifié(s)

- `.claude/agents/verificateur.md` — modifié
- `.gitignore` — modifié
- `CLAUDE.md` — modifié
- `README.md` — modifié
- `compose.yaml` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `config/packages/rate_limiter.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/vich_uploader.yaml` — modifié
- `config/preload.php` — modifié
- `docker/nginx/default.conf` — modifié
- `docker/php/php.ini` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/decisions/0004-back-office.md` — modifié
- `src/Controller/Admin/BrandCrudController.php` — modifié
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/Admin/GuardedDeletionTrait.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Dto/Cart/CartSummary.php` — modifié
- `src/Dto/CheckoutData.php` — modifié
- `src/Dto/RegistrationData.php` — modifié
- `src/Entity/Embeddable/Address.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Entity/OrderItem.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/User.php` — modifié
- `src/EventSubscriber/OrderPaidSubscriber.php` — modifié
- `src/EventSubscriber/OrderShippedSubscriber.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `src/Form/Admin/StockAdjustmentType.php` — modifié
- `src/Form/CheckoutFormType.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Payment/PaymentProcessor.php` — modifié
- `src/Pricing/Vat.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/UserRepository.php` — modifié
- `src/Security/GuestOrderAccess.php` — modifié
- `src/Security/Voter/OrderVoter.php` — modifié
- `src/Service/Admin/AdminOrderTransitioner.php` — modifié
- `src/Service/Admin/AdminUserGuard.php` — modifié
- `src/Service/Admin/DeletionPolicy.php` — modifié
- `src/Service/Admin/StockAdjuster.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Service/Checkout/OrderPlacer.php` — modifié
- `src/Service/Checkout/OrderReferenceGenerator.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `src/Twig/PriceExtension.php` — modifié
- `symfony.lock` — modifié
- `templates/_partials/product_card.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/product/show.html.twig` — modifié
- `tests/Functional/Admin/AccesAdminTest.php` — modifié
- `tests/Functional/Admin/CommandeAdminTest.php` — modifié
- `tests/Functional/Admin/CorrectifsAuditEtape11Test.php` — modifié
- `tests/Functional/Admin/LocaleFrancaiseTest.php` — modifié
- `tests/Functional/Admin/ProduitAdminTest.php` — modifié
- `tests/Functional/Admin/SuppressionCatalogueAdminTest.php` — modifié
- `tests/Functional/Admin/TableauDeBordAdminTest.php` — modifié
- `tests/Functional/Admin/UtilisateurAdminTest.php` — modifié
- `tests/Functional/Controller/AuthentificationTest.php` — modifié
- `tests/Functional/Controller/CartTest.php` — modifié
- `tests/Functional/Controller/CatalogueTest.php` — modifié
- `tests/Functional/Controller/CheckoutTest.php` — modifié
- `tests/Functional/Controller/PaiementTest.php` — modifié
- `tests/Integration/Admin/AdminOrderTransitionerTest.php` — modifié
- `tests/Integration/Admin/ArchitectureAdminTest.php` — modifié
- `tests/Integration/Admin/CorrectifsAuditEtape11Test.php` — modifié
- `tests/Integration/Admin/DashboardStatsTest.php` — modifié
- `tests/Integration/Admin/DeletionPolicyTest.php` — modifié
- `tests/Integration/Admin/StockAdjusterTest.php` — modifié
- `tests/Integration/EventSubscriber/OrderPaidSubscriberTest.php` — modifié
- `tests/Integration/Payment/PaymentProcessorTest.php` — modifié
- `tests/Integration/Repository/OrderRepositoryTest.php` — modifié
- `tests/Integration/Repository/ProductRepositoryTest.php` — modifié
- `tests/Integration/Security/UserRegistrarTest.php` — modifié
- `tests/Integration/Service/Checkout/OrderPlacerTest.php` — modifié
- `tests/Integration/Workflow/OrderProcessTest.php` — modifié
- `tests/Unit/Architecture/GardeStatutTest.php` — modifié
- `tests/Unit/Dto/CheckoutDataTest.php` — modifié
- `tests/Unit/Dto/RegistrationDataTest.php` — modifié
- `tests/Unit/Service/CartServiceTest.php` — modifié
- `tests/bootstrap.php` — modifié
- `.php-cs-fixer.dist.php` — créé
- `docs/architecture/overview.md` — créé
- `docs/devops/docker-setup.md` — créé
- `phpstan.dist.neon` — créé
- `src/Dto/InputRules.php` — créé
- `src/Security/LoginRateLimiter.php` — créé
- `tests/Functional/CorrectifsAuditEtape12Test.php` — créé
- `tests/Integration/Doctrine/ModeleDoctrineTest.php` — créé
- `tests/Integration/Payment/PaymentProcessorMultiLignesTest.php` — créé
- `tests/Support/TrouveEntites.php` — créé
- `tests/Unit/Dto/RegleSaisieTest.php` — créé
- `tests/Unit/Entity/AddressTest.php` — créé
- `tests/Unit/Entity/OrderItemTest.php` — créé
- `tests/Unit/Entity/OrderTest.php` — créé
- `tests/Unit/Pricing/VatTest.php` — créé
- `tests/object-manager.php` — créé
- `documentation-dev/2026-12-11_12-40_Qualite-securite-documentation-etape-12.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

(La majorité des fichiers de `src/`, `tests/` et `config/` n'ont changé que par le formatage PHP-CS-Fixer ou des annotations PHPStan.)

## Résumé des changements

- **Tests** : couverture du modèle et du mapping Doctrine (cas de l'ADR 0002), paiement multi-lignes ; panier, commande, paiement et workflow déjà couverts. 548 tests au total, 0 skip. Couverture non mesurée (ni Xdebug ni PCOV dans l'image).
- **Qualité** : PHPStan niveau 8 (`phpstan.dist.neon`, extensions Symfony/Doctrine/PHPUnit), PHP-CS-Fixer (`.php-cs-fixer.dist.php`, `migrations/` exclues) ; scripts `composer phpstan`, `composer cs`, `composer cs:fix`, intégrés à `verificateur`.
- **Documentation** : vue d'ensemble de l'architecture (diagramme Mermaid du workflow), guide Docker (dont la commande `GRANT` sur volume existant), schéma BDD corrigé, README réécrit, ADR 0004 aligné sur le code.
- **Sécurité (audit complet)** :
  - H1 : phpMyAdmin, Mailpit, MariaDB liés à `127.0.0.1` ; site 8000 ouvert au LAN (choix utilisateur, tests mobiles) ; phpMyAdmin sans auto-login.
  - M1 : `X-Frame-Options: DENY`, `CSP frame-ancestors 'none'`, `nosniff`, `Referrer-Policy` sur toutes les réponses nginx.
  - M2 : noms d'inscription soumis à la règle du checkout ; adresses sans `@`, `<`, `>`, `www.`, domaine nu.
  - B1 : versions nginx/PHP masquées. B2 : admin remember-me traité comme un client dans `OrderVoter`. B3 : Liip limité à `public/uploads/products`. B4 : noms de fichiers aléatoires, images corrompues refusées. B5 : limiteur de connexion par compte (20/h) en plus des limiteurs IP.
  - H2 et M3 (préproduction : `APP_ENV=prod`, `--no-dev`, profiler bloqué, `trusted_proxies`, cookies `Secure`, HSTS) reportés à l'étape 13 (choix utilisateur).
- Conteneurs recréés (`docker compose up -d --build`, volume de base conservé).

## Raison

Étape 12 du PLAN.md : qualité (tests, analyse statique, style), audit de sécurité complet avant la préproduction, documentation du projet. Outillage PHPStan + PHP-CS-Fixer et périmètre des correctifs choisis par l'utilisateur.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml` (config, translations), `composer phpstan` (niveau 8, 0 erreur), `composer cs` (0 fichier), `schema:update --dump-sql` vide, PHPUnit 548 tests / 2060 assertions / 0 skip ; `strict_types` partout ; en-têtes HTTP conformes, aucune version exposée.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions », « Points ouverts ». `PLAN.md` : étape 12 cochée.

## Message de commit proposé

```
chore: qualité, sécurité et documentation (étape 12)

- PHPStan niveau 8 et PHP-CS-Fixer, code rendu conforme
- Tests du modèle, du mapping Doctrine et du paiement multi-lignes (548 tests)
- Audit complet : ports Docker en loopback, en-têtes de sécurité nginx,
  versions masquées, règles de saisie anti-hameçonnage, OrderVoter admin
  pleinement authentifié, Liip et namer Vich durcis, limiteur de connexion
  par compte
- Docs : architecture, Docker, schéma BDD, README, ADR 0004 aligné

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
