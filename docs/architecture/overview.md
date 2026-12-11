# Vue d'ensemble de l'architecture

Boutique factice d'instruments à vent (« Souffle & Anche »), destinée à la Belgique, avec des prix TTC. Le projet est un démonstrateur technique : le paiement, l'expédition et l'envoi d'emails sont simulés, mais la logique métier (commande, stock, TVA, workflow) suit les règles de production.

Décisions structurantes : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md), [ADR 0002 — Marque, TVA, livraison et commande en invité](decisions/0002-marque-tva-livraison-invite.md), [ADR 0003 — Panier, checkout et workflow](decisions/0003-panier-checkout-workflow.md), [ADR 0004 — Back-office EasyAdmin](decisions/0004-back-office.md). Schéma détaillé : [database-schema.md](database-schema.md). Infrastructure : [docker-setup.md](../devops/docker-setup.md).

## Stack

| Domaine | Choix (vérifié dans `composer.json` et `docker/php/Dockerfile`) |
|---|---|
| Langage | PHP 8.5 (image `php:8.5-fpm`), `declare(strict_types=1)` partout |
| Framework | Symfony 7.4 LTS (`--webapp`) |
| Base | MariaDB 11.4, Doctrine ORM 3 (migrations uniquement) |
| Front | Twig, AssetMapper et ImportMap (aucun Node.js), Symfony UX (Live Components, Turbo, Twig Components) |
| Images | VichUploaderBundle (stockage), LiipImagineBundle (driver `gd`, miniatures `product_thumbnail` et `product_detail`) |
| Back-office | EasyAdminBundle 5 |
| Workflow | `symfony/workflow`, `state_machine` `order_process` |
| Données de démo | doctrine/doctrine-fixtures-bundle + zenstruck/foundry (dev) |
| Tests | PHPUnit 13 (`tests/Unit`, `tests/Integration`, `tests/Functional`) |

## Organisation de `src/`

| Dossier | Contenu |
|---|---|
| `Controller/` | Contrôleurs maigres : `HomeController`, `ProductController` (`/catalogue`), `CartController` (`/panier`), `CheckoutController` (`/commander`), `FakePaymentController` (`/paiement/{id}`), `OrderController` (`/commande/{id}`), `AccountController` (`/compte`), `RegistrationController`, `SecurityController` |
| `Controller/Admin/` | CRUD EasyAdmin : `DashboardController`, `ProductCrudController`, `CategoryCrudController`, `BrandCrudController`, `OrderCrudController`, `UserCrudController`, `GuardedDeletionTrait` |
| `Service/` | `CartService` (panier en session), `ShippingCostCalculator` (frais de port), `CartException` |
| `Service/Checkout/` | `OrderPlacer` (création de la commande), `OrderReferenceGenerator`, `OrderTrackingUrlGenerator` (lien signé invité), exceptions `EmptyCartException`, `CartChangedException` |
| `Service/Admin/` | `AdminOrderTransitioner` (transitions depuis le back-office), `StockAdjuster`, `DeletionPolicy`, `AdminUserGuard`, `DashboardStats` |
| `Payment/` | `PaymentGatewayInterface`, `FakePaymentGateway`, `PaymentProcessor`, `PaymentResult`, `PaymentException` |
| `Pricing/` | `Vat` : extraction de la TVA d'un montant TTC, en entier |
| `Entity/` | `User`, `Product`, `Category`, `Brand`, `Order`, `OrderItem`, `Embeddable/Address` |
| `Enum/` | `OrderStatus` (états du workflow), `VatRate` (taux belges en points de base) |
| `Repository/` | Requêtes Doctrine (catalogue paginé, commandes, produits) |
| `Dto/` | DTO `readonly` : `CheckoutData`, `RegistrationData`, `CatalogueQuery`, `ProductPage`, `ShippingQuote`, `Cart/CartLine`, `Cart/CartSummary`, `Admin/StockAdjustmentData` |
| `Form/` | `CheckoutFormType`, `RegistrationFormType`, `Admin/StockAdjustmentType` |
| `EventSubscriber/` | `OrderPaidSubscriber` (`completed.pay`), `OrderShippedSubscriber` (`completed.ship`), `ClearGuestOrderAccessSubscriber` (`LoginSuccessEvent`) |
| `Security/` | `UserRegistrar`, `GuestOrderAccess` (accès invité en session), `Voter/OrderVoter` (`ORDER_VIEW`, `ORDER_PAY`), `EmailAlreadyUsedException` |
| `Twig/` | Extensions : filtre `|price`, fonction `nav_categories()` |
| `Twig/Components/` | Live Components : `AddToCartButtonComponent`, `CartLiveComponent`, `CartBadgeComponent` (gabarits dans `templates/components/`) |
| `DataFixtures/`, `Story/`, `Factory/` | Données de démo : `AppFixtures` délègue à `AppStory` ; factories Foundry `UserFactory`, `ProductFactory`, `CategoryFactory`, `BrandFactory`, `OrderFactory` |

Règles de dépendance : les contrôleurs appellent des services et des repositories, sans logique métier ni requête complexe. Les calculs monétaires sont dans `Pricing/Vat` et dans les entités (`Order`, `OrderItem`). Le paiement ne dépend que de `PaymentGatewayInterface`.

## Parcours principaux

1. **Catalogue** : `/catalogue` (pagination de 12 produits, filtre par catégorie) et `/catalogue/{id}` (identifiant UUID). Les miniatures sont générées à la demande par LiipImagine.
2. **Panier** : `AddToCartButtonComponent` appelle `CartService::add()`. Le panier, stocké en session sous la forme `[productUuid => quantité]`, est affiché et modifié par `CartLiveComponent` sur `/panier`. `CartBadgeComponent` (en-tête) se met à jour par l'événement Live `cart:updated`. Aucun `fetch()` manuel. Limites : 10 unités par ligne (et au plus le stock), 30 lignes.
3. **Checkout** : `/commander` valide `CheckoutData` (formulaire ; contact demandé seulement à un invité). `OrderPlacer::place()` contrôle le stock hors transaction, puis, dans `wrapInTransaction`, crée la `Order` avec les snapshots des lignes, applique les frais de port (`ShippingCostCalculator`) et la transition `submit` (`cart` → `pending_payment`). Le panier est vidé après le commit. Le client est redirigé vers `PaymentGatewayInterface::startPayment()`.
4. **Paiement factice** : `/paiement/{id}` affiche trois actions. `POST /paiement/{id}/{succes|echec|abandon}` appelle `PaymentProcessor::process()` :
   - `succes` : transaction avec verrou pessimiste sur la commande puis sur les produits (triés par id), contrôle du stock, transition `pay`. Le stock est décrémenté par `OrderPaidSubscriber`.
   - `echec` : aucune transition, message flash, retour à la page de commande.
   - `abandon` : transition `cancel`.
5. **Workflow** : voir le diagramme ci-dessous. Les abonnés réagissent aux événements `completed`.
6. **Suivi** : `/commande/{id}` (voter `ORDER_VIEW`, refus en 404). Un invité peut revenir par le lien signé `/commande/{id}/suivi` (valable 7 jours). `/commande/{id}/payer` reprend un paiement en attente.
7. **Back-office** : `/admin`, réservé à `ROLE_ADMIN`. Les commandes sont en lecture seule, avec trois transitions : `ship`, `cancel`, `refund`. Le stock s'ajuste par un ajustement relatif sous verrou.

## Cycle de vie de la commande (`order_process`)

Configuration : `config/packages/workflow.yaml` (`state_machine`, marking store `method` sur la propriété `marking`, places `App\Enum\OrderStatus::*`). La commande n'a pas de `setStatus()` : seul le workflow écrit le statut.

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : submit (checkout)
    cart --> cancelled : cancel
    pending_payment --> paid : pay (PaymentProcessor, succès)
    pending_payment --> cancelled : cancel (PaymentProcessor, abandon)
    paid --> shipped : ship (back-office)
    paid --> refunded : refund (back-office)
    shipped --> refunded : refund (back-office)
```

| Transition | Depuis | Vers | Déclenchée par |
|---|---|---|---|
| `submit` | `cart` | `pending_payment` | `OrderPlacer` (checkout), garde `is_valid(subject, ['Default', 'checkout'])` |
| `pay` | `pending_payment` | `paid` | `PaymentProcessor` uniquement (exclue du back-office) |
| `cancel` | `cart`, `pending_payment` | `cancelled` | `PaymentProcessor` (abandon), back-office |
| `ship` | `paid` | `shipped` | back-office (`AdminOrderTransitioner`) |
| `refund` | `paid`, `shipped` | `refunded` | back-office |

Événements et effets :

- `workflow.order_process.completed.pay` : `OrderPaidSubscriber` décrémente le stock de chaque produit (`Product::decreaseStock()`) et envoie l'email de confirmation. Il s'exécute dans la transaction du paiement.
- `workflow.order_process.completed.ship` : `OrderShippedSubscriber` mémorise la commande. L'email d'expédition part **après le commit**, via `sendPending()` appelé par `AdminOrderTransitioner`. Une panne SMTP ne bloque pas l'expédition.
- `refund` : aucun abonné. Le remboursement ne remet pas le stock en place et n'appelle aucune passerelle (décision de l'ADR 0004 § 2).

## Montants, TVA et port

- Tous les montants sont des entiers en **centimes** (`19,99 €` = `1999`). Aucun `float` ni `DECIMAL` ; le formatage est fait par le filtre Twig `|price`, en arithmétique entière.
- Les prix saisis (`Product.priceInCents`) et les frais de port sont **TTC**. Le taux de TVA (`VatRate`, en points de base : 2100, 1200, 600, 0) est figé sur chaque ligne à l'achat.
- `Pricing\Vat::extractFromGross()` calcule la TVA contenue dans un montant TTC, arrondie au centime le plus proche, demi au supérieur, en entier. Il est appelé par `OrderItem` (une fois par ligne, à la construction) et par `Order::applyShipping()`.
- Totaux de `Order` (`recalculateTotals()`, à chaque ajout de ligne ou de port) : sous-total = Σ lignes TTC ; total TTC = sous-total + port ; TVA = Σ TVA des lignes + TVA du port ; HT = TTC − TVA.
- Frais de port (`app.shipping.*`) : forfait 9,90 €, gratuit à partir de 300 € de sous-total TTC, TVA du port 21 %. Livraison en Belgique uniquement.

## Snapshots

`OrderItem` est une archive immuable : nom, marque, image, prix unitaire TTC et taux de TVA sont copiés depuis le produit à la construction, sans setter. `Order` copie aussi l'email, le prénom, le nom et l'adresse de livraison (embeddable `Address`, colonnes `shipping_*`). Une commande reste lisible si le produit, la marque ou le compte client disparaissent (`product_id` passe à `NULL`, `customer_id` aussi).

Le schéma complet est dans [database-schema.md](database-schema.md).

## Sécurité

- **Rôles** : `ROLE_USER` (implicite), `ROLE_ADMIN` (hiérarchie `ROLE_ADMIN` → `ROLE_USER`). `access_control` : `^/admin` exige `ROLE_ADMIN` et `IS_AUTHENTICATED_FULLY` ; `^/compte` exige `ROLE_USER`. Chaque contrôleur `Controller/Admin/*` porte aussi `#[IsGranted]` (défense en profondeur).
- **Authentification** : formulaire de connexion (`app_login`), limitation des tentatives (5 par minute), remember-me 7 jours signé avec le mot de passe. Mots de passe hachés (`auto`), 12 caractères minimum à l'inscription.
- **CSRF** : formulaires protégés par jetons *stateless* (`submit`, `authenticate`, `logout`, `payment`, `config/packages/csrf.yaml`). Le logout est en POST.
- **Accès aux commandes** : `OrderVoter` accorde `ORDER_VIEW` à l'admin, au client propriétaire, ou à la session qui a passé la commande (`GuestOrderAccess`). `ORDER_PAY` exige en plus le statut `pending_payment`. Un refus renvoie **404** pour ne pas confirmer l'existence d'une commande. Connecter un compte efface l'accès invité de la session (`ClearGuestOrderAccessSubscriber`).
- **URL signées** : le suivi invité (`/commande/{id}/suivi`) est vérifié par `#[IsSignatureValid]` ; le lien (`OrderTrackingUrlGenerator`) expire après 7 jours.
- **Limiteurs** (`config/packages/rate_limiter.yaml`) : inscription 5 par 15 min ; checkout 10 par 15 min et par IP ; checkout 3 par heure et par email.
- **Hôtes** : `framework.trusted_hosts` lu dans `TRUSTED_HOSTS` (défaut `localhost` et `127.0.0.1`).
- **Uploads** : images JPEG, PNG ou WebP, 2 Mo maximum, 4000 px de côté maximum ; aucune suppression de fichier depuis le back-office (ADR 0004 § 4).

## Emails

- Expéditeur : `app.mailer.from` (« Souffle & Anche »). Gabarits : `templates/emails/order_confirmation.*` et `order_shipped.*`.
- **Dev et test** : `SendEmailMessage` routé en `sync` (`config/packages/messenger.yaml`). Les emails arrivent tout de suite dans Mailpit.
- **Hors dev et test** (préproduction, production) : routage `async` sur le transport Doctrine. Le message est écrit dans la même transaction que le changement de statut, puis consommé par `messenger:consume async`. Un transport non Doctrine enverrait le message avant le commit : à éviter.

## Paiement et extensibilité

`PaymentGatewayInterface::startPayment(Order): string` renvoie l'URL de paiement. L'implémentation factice (`FakePaymentGateway`, `#[AsAlias]`) renvoie vers `FakePaymentController`. Les contrôleurs ne dépendent que de l'interface, et le résultat est toujours traité par `PaymentProcessor`. Pour brancher Stripe (mode test, composant `Webhook`), il suffit d'ajouter une implémentation et de changer l'alias, sans modifier les contrôleurs. Le traitement du webhook et le remboursement côté passerelle ne sont pas encore écrits.

## Limites connues

- La passerelle factice est active dans **tous** les environnements (bandeau « Mode démonstration » sur la page de paiement, mention « Boutique de démonstration » dans le pied de page). À conditionner avant toute mise en production réelle.
- Commandes `pending_payment` sans expiration automatique.
- Vérification d'email à l'inscription non faite ; l'inscription révèle l'existence d'un email (limitée par le limiteur).
- Locale : `default_locale: fr` ; les messages d'authentification sont encore en partie codés en dur dans `templates/security/login.html.twig`.
- Pas de pipeline CI dans le dépôt pour l'instant (`.github/` absent).

## Décisions d'architecture

| ADR | Sujet |
|---|---|
| [0001](decisions/0001-modele-de-donnees.md) | Modèle de données, UUIDv7, montants en centimes, statut écrit par le workflow |
| [0002](decisions/0002-marque-tva-livraison-invite.md) | Marque, TVA par ligne, adresse et frais de port, commande en invité |
| [0003](decisions/0003-panier-checkout-workflow.md) | Panier en session, composants Live, checkout, workflow, accès invité |
| [0004](decisions/0004-back-office.md) | Back-office EasyAdmin : accès, transitions, stock, images, suppressions |
