# Panier (étape 8) et commande + workflow order_process (étape 9)

- **Date** : 2026-12-11 11:10
- **Branche** : features/11-comm

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Constat que l'étape 8 n'existait pas ; choix utilisateur « faire 8 puis 9 » ; orchestration, contrôle du `workflow:dump`, fiche, MEMORY, PLAN |
| architecte | opus | ADR 0003 (panier, composants Live, port, workflow, checkout, accès invité, fixtures, tests) ; 4 lignes de « Décisions » dans MEMORY ; aucune migration nécessaire |
| dev-symfony | sonnet | Étape 8 : CartService, DTO panier, ShippingCostCalculator, 3 composants Live, page `/panier`, badge du header — 66 tests verts |
| dev-symfony | sonnet | Étape 9 : workflow `order_process`, CheckoutData + formulaire, limiteur, OrderPlacer (transaction), référence, OrderVoter, GuestOrderAccess, URL de suivi signée, `/compte`, OrderFactory/AppStory — 66 tests verts, diff de migration vide |
| testeur | sonnet | 189 tests ajoutés (255 au total, verts) ; 3 anomalies signalées sans toucher au code de production |
| dev-symfony | sonnet | Correction des 3 anomalies + tests de non-régression — 258 tests verts |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : anomalies relevées par `testeur` renvoyées à `dev-symfony` (commande créée avec une quantité réduite silencieusement si le stock baisse avant validation ; notice anonyme pour un produit inactif ; regex du checkout acceptant un `\n` final), corrigées au premier passage.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `assets/styles/app.css` — modifié
- `config/packages/rate_limiter.yaml` — modifié
- `config/packages/workflow.yaml` — modifié
- `config/services.yaml` — modifié
- `src/Controller/AccountController.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/product/show.html.twig` — modifié
- `tests/Integration/Repository/ProductRepositoryTest.php` — modifié
- `docs/architecture/decisions/0003-panier-checkout-workflow.md` — créé
- `src/Controller/CartController.php` — créé
- `src/Controller/CheckoutController.php` — créé
- `src/Controller/OrderController.php` — créé
- `src/Dto/Cart/CartLine.php` — créé
- `src/Dto/Cart/CartSummary.php` — créé
- `src/Dto/CheckoutData.php` — créé
- `src/Dto/ShippingQuote.php` — créé
- `src/Form/CheckoutFormType.php` — créé
- `src/Security/GuestOrderAccess.php` — créé
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Service/CartException.php` — créé
- `src/Service/CartService.php` — créé
- `src/Service/Checkout/CartChangedException.php` — créé
- `src/Service/Checkout/EmptyCartException.php` — créé
- `src/Service/Checkout/OrderPlacer.php` — créé
- `src/Service/Checkout/OrderReferenceGenerator.php` — créé
- `src/Service/Checkout/OrderTrackingUrlGenerator.php` — créé
- `src/Service/ShippingCostCalculator.php` — créé
- `src/Twig/Components/AddToCartButtonComponent.php` — créé
- `src/Twig/Components/CartBadgeComponent.php` — créé
- `src/Twig/Components/CartLiveComponent.php` — créé
- `templates/cart/index.html.twig` — créé
- `templates/checkout/index.html.twig` — créé
- `templates/components/AddToCartButtonComponent.html.twig` — créé
- `templates/components/CartBadgeComponent.html.twig` — créé
- `templates/components/CartLiveComponent.html.twig` — créé
- `templates/order/show.html.twig` — créé
- `tests/Functional/Controller/CartTest.php` — créé
- `tests/Functional/Controller/CheckoutTest.php` — créé
- `tests/Integration/Repository/OrderRepositoryTest.php` — créé
- `tests/Integration/Service/Checkout/OrderPlacerTest.php` — créé
- `tests/Integration/Workflow/OrderProcessTest.php` — créé
- `tests/Unit/Architecture/GardeStatutTest.php` — créé
- `tests/Unit/Dto/CheckoutDataTest.php` — créé
- `tests/Unit/Security/GuestOrderAccessTest.php` — créé
- `tests/Unit/Service/CartServiceTest.php` — créé
- `tests/Unit/Service/Checkout/OrderReferenceGeneratorTest.php` — créé
- `tests/Unit/Service/ShippingCostCalculatorTest.php` — créé
- `documentation-dev/2026-12-11_11-10_Panier-et-commande-etapes-8-9.md` — créé

## Résumé des changements

- Panier en session (`[uuid => quantité]`, 1..min(10, stock), 30 lignes max), purge/normalisation avec notices, aucune session démarrée en simple lecture.
- Composants Live `AddToCartButtonComponent`, `CartLiveComponent`, `CartBadgeComponent` reliés par `emit('cart:updated')` ; aucun `fetch()`.
- Frais de port par `ShippingCostCalculator` (990 TTC, gratuit dès 30000, TVA 21 %), paramètres `app.shipping.*`.
- Workflow `order_process` (`state_machine`, places `OrderStatus`, transitions submit/pay/ship/cancel/refund, garde `is_valid` sur submit) ; entité `Order` inchangée, aucune migration.
- Checkout `/commander` (invité ou client connecté, BE uniquement), commande créée par `OrderPlacer` dans une transaction (snapshot, port, `submit`), panier vidé après commit ; POST refusé et retour au panier si le panier a été normalisé.
- Page `/commande/{id}` protégée par `OrderVoter` (404 sinon), suivi invité par URL signée 30 jours, liste des commandes dans `/compte`.
- Fixtures : port calculé par le service, commandes soumises et une annulée.

## Raison

Étapes 8 et 9 du PLAN : l'étape 9 dépendait du panier, absent de toutes les branches ; l'utilisateur a choisi de faire les deux sur `features/11-comm`.

## Vérification

`verificateur` : **OK** — lint:container, lint:twig (14), lint:yaml (33) OK ; PHPUnit 258 tests, 831 assertions, 3 skips `/admin` connus ; `workflow:dump order_process` (6 places, 5 transitions) ; `migrations:diff` « No changes detected » ; `schema:validate` OK ; fixtures OK ; strict_types, pas de float pour les montants, pas de `setStatus(` ni de `fetch(`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Décisions » (ADR 0003, par `architecte`), « Points ouverts » (2 résolus, 2 ajoutés).

## Message de commit proposé

```
feat: panier Live, checkout et workflow order_process (étapes 8 et 9)
```
