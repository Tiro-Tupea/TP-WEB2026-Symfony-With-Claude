# Vue d'ensemble de l'architecture

Boutique factice d'instruments à vent (« Souffle & Anche »), destinée à la Belgique, avec des prix TTC. Le projet est un démonstrateur technique : le paiement, l'expédition et l'envoi d'emails sont simulés, mais la logique métier (commande, stock, TVA, workflow) suit les règles de production. L'interface publique est disponible en français et en anglais.

Décisions structurantes : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md), [ADR 0002 — Marque, TVA, livraison et commande en invité](decisions/0002-marque-tva-livraison-invite.md), [ADR 0003 — Panier, checkout et workflow](decisions/0003-panier-checkout-workflow.md), [ADR 0004 — Back-office EasyAdmin](decisions/0004-back-office.md), [ADR 0005 — Intégration du design](decisions/0005-integration-design.md), [ADR 0006 — Traduction anglaise](decisions/0006-traduction-anglais.md). Schéma détaillé : [database-schema.md](database-schema.md). Traductions : [traduction.md](traduction.md) (guide). Infrastructure : [docker-setup.md](../devops/docker-setup.md).

## Stack

| Domaine | Choix (vérifié dans `composer.json` et `docker/php/Dockerfile`) |
|---|---|
| Langage | PHP 8.5 (image `php:8.5-fpm`), `declare(strict_types=1)` partout |
| Framework | Symfony 7.4 LTS (`--webapp`) |
| Base | MariaDB 11.4, Doctrine ORM 3 (migrations uniquement) |
| Front | Twig, AssetMapper et ImportMap (aucun Node.js), Symfony UX (Live Components, Turbo, Twig Components) |
| Images | VichUploaderBundle (stockage), LiipImagineBundle (driver `gd`, miniatures `product_thumbnail`, `product_detail` et `product_card`) |
| Back-office | EasyAdminBundle 5 |
| Workflow | `symfony/workflow`, `state_machine` `order_process` |
| Traduction | Symfony Translation, locales `fr` (défaut) et `en`, catalogues YAML au format ICU (`translations/`) |
| Données de démo | doctrine/doctrine-fixtures-bundle + zenstruck/foundry (dev) |
| Tests | PHPUnit 13 (`tests/Unit`, `tests/Integration`, `tests/Functional`) |

## Organisation de `src/`

| Dossier | Contenu |
|---|---|
| `Controller/` | Contrôleurs maigres, préfixés par la locale (`/{_locale}/…`) : `HomeController`, `ProductController` (`/catalogue`), `CartController` (`/panier`), `CheckoutController` (`/commander`), `FakePaymentController` (`/paiement/{id}`), `OrderController` (`/commande/{id}`), `AccountController` (`/compte`), `RegistrationController`, `SecurityController`. `LocaleRedirectController` gère la racine `/` (hors préfixe) |
| `Controller/Admin/` | CRUD EasyAdmin : `DashboardController`, `ProductCrudController`, `CategoryCrudController`, `BrandCrudController`, `OrderCrudController`, `UserCrudController`, `GuardedDeletionTrait` |
| `Service/` | `CartService` (panier en session), `ShippingCostCalculator` (frais de port), `CartException` |
| `Service/Checkout/` | `OrderPlacer` (création de la commande), `OrderReferenceGenerator`, `OrderTrackingUrlGenerator` (lien signé invité, locale explicite), exceptions `EmptyCartException`, `CartChangedException` |
| `Service/Admin/` | `AdminOrderTransitioner` (transitions depuis le back-office), `StockAdjuster`, `DeletionPolicy`, `AdminUserGuard`, `DashboardStats` |
| `Payment/` | `PaymentGatewayInterface`, `FakePaymentGateway`, `PaymentProcessor`, `PaymentResult`, `PaymentException` |
| `Pricing/` | `Vat` : extraction de la TVA d'un montant TTC, en entier |
| `Entity/` | `User`, `Product`, `Category`, `Brand`, `Order`, `OrderItem`, `Embeddable/Address` |
| `Enum/` | `OrderStatus` (états du workflow), `VatRate` (taux belges en points de base), `CatalogueSort` (tri du catalogue). Les trois implémentent `TranslatableInterface` |
| `Translation/` | `TranslatableExceptionTrait` : exceptions affichables traduites, `getMessage()` resté en français |
| `Repository/` | Requêtes Doctrine (catalogue paginé, commandes, produits) |
| `Dto/` | DTO `readonly` : `CheckoutData`, `RegistrationData`, `CatalogueQuery`, `ProductPage`, `ShippingQuote`, `Cart/CartLine`, `Cart/CartSummary`, `Admin/StockAdjustmentData` |
| `Form/` | `CheckoutFormType`, `RegistrationFormType`, `Admin/StockAdjustmentType` |
| `EventSubscriber/` | `OrderPaidSubscriber` (`completed.pay`), `OrderShippedSubscriber` (`completed.ship`), `ClearGuestOrderAccessSubscriber` (`LoginSuccessEvent`) |
| `Security/` | `UserRegistrar`, `GuestOrderAccess` (accès invité en session), `Voter/OrderVoter` (`ORDER_VIEW`, `ORDER_PAY`), `EmailAlreadyUsedException` |
| `Twig/` | Extensions : filtre `\|price` (selon la locale), `nav_categories()` (`CategoryNavExtension`), `locale_alternates()` (`LocaleSwitcherExtension`) |
| `Twig/Components/` | Live Components : `AddToCartButtonComponent`, `CartLiveComponent`, `CartBadgeComponent` (gabarits dans `templates/components/`) |
| `DataFixtures/`, `Story/`, `Factory/` | Données de démo : `AppFixtures` délègue à `AppStory` ; factories Foundry `UserFactory`, `ProductFactory`, `CategoryFactory`, `BrandFactory`, `OrderFactory` |
| `translations/` (racine du dépôt) | Catalogues `messages+intl-icu`, `emails+intl-icu`, `validators` (`fr` et `en`), `security.fr.yaml` |

Règles de dépendance : les contrôleurs appellent des services et des repositories, sans logique métier ni requête complexe. Les calculs monétaires sont dans `Pricing/Vat` et dans les entités (`Order`, `OrderItem`). Le paiement ne dépend que de `PaymentGatewayInterface`.

## Parcours principaux

Toutes les URL du front sont préfixées par la locale : `/fr/…` ou `/en/…` (voir [Internationalisation](#internationalisation)). Les exemples ci-dessous sont en français.

1. **Catalogue** : `/fr/catalogue` (pagination de 12 produits, filtre par catégorie) et `/fr/catalogue/{id}` (identifiant UUID). Les miniatures sont générées à la demande par LiipImagine.
2. **Panier** : `AddToCartButtonComponent` appelle `CartService::add()`. Le panier, stocké en session sous la forme `[productUuid => quantité]`, est affiché et modifié par `CartLiveComponent` sur `/fr/panier`. `CartBadgeComponent` (en-tête) se met à jour par l'événement Live `cart:updated`. Aucun `fetch()` manuel. Limites : 10 unités par ligne (et au plus le stock), 30 lignes.
3. **Checkout** : `/fr/commander` valide `CheckoutData` (formulaire ; contact demandé seulement à un invité). `OrderPlacer::place()` contrôle le stock hors transaction, puis, dans `wrapInTransaction`, crée la `Order` avec les snapshots des lignes, applique les frais de port (`ShippingCostCalculator`) et la transition `submit` (`cart` → `pending_payment`). Le panier est vidé après le commit. Le client est redirigé vers `PaymentGatewayInterface::startPayment()`.
4. **Paiement factice** : `/fr/paiement/{id}` affiche trois actions. `POST /fr/paiement/{id}/{succes|echec|abandon}` appelle `PaymentProcessor::process()` :
   - `succes` : transaction avec verrou pessimiste sur la commande puis sur les produits (triés par id), contrôle du stock, transition `pay`. Le stock est décrémenté par `OrderPaidSubscriber`.
   - `echec` : aucune transition, message flash, retour à la page de commande.
   - `abandon` : transition `cancel`.
5. **Workflow** : voir le diagramme ci-dessous. Les abonnés réagissent aux événements `completed`.
6. **Suivi** : `/fr/commande/{id}` (voter `ORDER_VIEW`, refus en 404). Un invité peut revenir par le lien signé `/fr/commande/{id}/suivi` (valable 7 jours). `/fr/commande/{id}/payer` reprend un paiement en attente.
7. **Back-office** : `/admin`, réservé à `ROLE_ADMIN`, sans préfixe de langue (français). Les commandes sont en lecture seule, avec trois transitions : `ship`, `cancel`, `refund`. Le stock s'ajuste par un ajustement relatif sous verrou.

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

- Tous les montants sont des entiers en **centimes** (`19,99 €` = `1999`). Aucun `float` ni `DECIMAL` ; le formatage est fait par le filtre Twig `|price`, en arithmétique entière, selon la locale : `1 234,56 €` en français, `€1,234.56` en anglais.
- Les prix saisis (`Product.priceInCents`) et les frais de port sont **TTC**. Le taux de TVA (`VatRate`, en points de base : 2100, 1200, 600, 0) est figé sur chaque ligne à l'achat.
- `Pricing\Vat::extractFromGross()` calcule la TVA contenue dans un montant TTC, arrondie au centime le plus proche, demi au supérieur, en entier. Il est appelé par `OrderItem` (une fois par ligne, à la construction) et par `Order::applyShipping()`.
- Totaux de `Order` (`recalculateTotals()`, à chaque ajout de ligne ou de port) : sous-total = Σ lignes TTC ; total TTC = sous-total + port ; TVA = Σ TVA des lignes + TVA du port ; HT = TTC − TVA.
- Frais de port (`app.shipping.*`) : forfait 9,90 €, gratuit à partir de 300 € de sous-total TTC, TVA du port 21 %. Livraison en Belgique uniquement.

## Snapshots

`OrderItem` est une archive immuable : nom, marque, image, prix unitaire TTC et taux de TVA sont copiés depuis le produit à la construction, sans setter. `Order` copie aussi l'email, le prénom, le nom et l'adresse de livraison (embeddable `Address`, colonnes `shipping_*`). Une commande reste lisible si le produit, la marque ou le compte client disparaissent (`product_id` passe à `NULL`, `customer_id` aussi).

Le schéma complet est dans [database-schema.md](database-schema.md).

## Internationalisation

Périmètre (ADR 0006) : interface publique en **français** (`fr`, défaut) et **anglais** (`en`). Le back-office `/admin` et le contenu en base (noms et descriptions des produits, catégories, marques) restent en français. Aucune migration.

**Routage**

- Préfixe `/{_locale}` sur toutes les routes du front, par l'import `controllers` de `config/routes.yaml` (`prefix: '/{_locale}'`, exigence `%app.locale_requirement%`). Le paramètre `app.locale_requirement` (`config/services.yaml`, valeur `fr|en`) doit lister exactement `framework.enabled_locales` (`config/packages/translation.yaml`) : un test le vérifie.
- Les slugs restent en français dans les deux langues : `/en/panier`, `/en/commande/{id}/suivi`. Les paramètres de requête aussi (`categorie`, `q`, `tri=prix-croissant`).
- **Racine `/`** : `App\Controller\LocaleRedirectController`, déclarée en YAML hors import préfixé. Réponse `302` vers `/fr` ou `/en` selon `Accept-Language` (`Request::getPreferredLanguage()`), repli `fr`, en-tête `Vary: Accept-Language`. Aucune session ni cookie.
- `/fr/` est redirigé en `301` vers `/fr`. Une locale non prise en charge (`/de/catalogue`) ou une URL sans préfixe (`/catalogue`, `/panier`) répond `404`. Aucune redirection des anciennes URL n'est prévue.
- **Non préfixées** : `/admin` (EasyAdmin, locale par défaut `fr`), `/media/cache/…` (LiipImagine), `/_wdt`, `/_profiler`, `/_error`, et les futurs webhooks (import dédié, hors préfixe).
- **Composants Live** : `/{_locale}/_components/…` (`config/routes/ux_live_component.yaml`). L'URL du composant suit la locale de la page ; le défaut `_locale: fr` ne sert qu'à la génération hors requête.
- **Aucune langue mémorisée** (ni session, ni cookie) : l'URL fait foi.

**Sélecteur de langue et balises**

- `App\Twig\LocaleSwitcherExtension`, fonction Twig `locale_alternates()` : pour chaque locale, l'URL de la page courante. La query string (requêtes `GET`) est conservée. Sur une page de suivi signée, l'URL de l'autre langue est re-signée avec la **même** échéance : le changement de langue ne prolonge jamais la validité. Hors page localisée (erreur, `/admin`), le sélecteur renvoie l'accueil de chaque langue.
- Partial `templates/_partials/locale_switcher.html.twig` (liens `FR` / `EN`, `hreflang`, `aria-current`, `data-turbo="false"`). Aucun JavaScript (ADR 0005).
- `base.html.twig` : `<html lang="{{ app.request.locale }}">` et `<link rel="alternate" hreflang>` pour chaque langue, `x-default` vers `fr`.

**Sécurité**

- `access_control` : `^/(?:fr|en)/compte` exige `ROLE_USER` (`^/admin` inchangé). `AccountController` porte aussi `#[IsGranted('ROLE_USER')]`.
- Connexion et déconnexion gardent la langue : `form_login`, `logout` et `default_target_path` utilisent des noms de route (`app_login`, `app_logout`, `app_home`), générés dans la langue courante.
- Le lien de suivi signé couvre le chemin, donc la locale. `OrderTrackingUrlGenerator::generate(Order $order, ?string $locale = null, ?\DateTimeImmutable $expiresAt = null)` passe `_locale` explicitement, ce qui permet la génération hors requête (fixtures, CLI).

**Traductions et formats**

- Catalogues dans `translations/` : `messages+intl-icu` (gabarits, formulaires, flashs, erreurs, enums, formats de date), `emails+intl-icu` (sujets et corps des emails), `validators` (messages `message:` des contraintes, format classique) et `security.fr.yaml` (surcharge française ; l'anglais est fourni par Symfony). Clés sémantiques (`catalogue.result_count`, `enum.order_status.paid`).
- Flashs traduits à l'ajout (contrôleur), gabarits sans `|trans` sur `{{ message }}`.
- Exceptions affichées (`CartException`, `PaymentException`, `EmptyCartException`, `CartChangedException`) : `TranslatableInterface` via `App\Translation\TranslatableExceptionTrait`. `getMessage()` reste en français pour les journaux.
- Enums `OrderStatus`, `CatalogueSort`, `VatRate` : méthode `trans()`. `label()` est conservé en français pour EasyAdmin.
- Dates : clé `format.datetime` (`d/m/Y à H:i` en fr, `d/m/Y \a\t H:i` en en), fuseau `Europe/Brussels`.
- Guide pour ajouter un texte, relire la parité et ajouter une langue : [traduction.md](traduction.md).

**Emails et locale**

- **Confirmation de paiement** : envoyée pendant `POST /{_locale}/paiement/{id}/{succes}`, dans la langue de la requête (`OrderPaidSubscriber`, `TemplatedEmail::locale()`). En CLI (fixtures) : `fr`.
- **Expédition** : déclenchée depuis `/admin` (sans préfixe), la langue du client n'est pas connue. L'email est **bilingue FR + EN** : sujet sur deux langues, corps français puis anglais (`templates/emails/_order_shipped_part.*`), lien de suivi invité par langue (`OrderShippedSubscriber`).

## Sécurité

- **Rôles** : `ROLE_USER` (implicite), `ROLE_ADMIN` (hiérarchie `ROLE_ADMIN` → `ROLE_USER`). `access_control` : `^/admin` exige `ROLE_ADMIN` et `IS_AUTHENTICATED_FULLY` ; `^/(?:fr|en)/compte` exige `ROLE_USER`. Chaque contrôleur `Controller/Admin/*` porte aussi `#[IsGranted]` (défense en profondeur).
- **Authentification** : formulaire de connexion (`app_login`), limitation des tentatives (5 par minute), remember-me 7 jours signé avec le mot de passe. Mots de passe hachés (`auto`), 12 caractères minimum à l'inscription.
- **CSRF** : formulaires protégés par jetons *stateless* (`submit`, `authenticate`, `logout`, `payment`, `config/packages/csrf.yaml`). Le logout est en POST.
- **Accès aux commandes** : `OrderVoter` accorde `ORDER_VIEW` à l'admin, au client propriétaire, ou à la session qui a passé la commande (`GuestOrderAccess`). `ORDER_PAY` exige en plus le statut `pending_payment`. Un refus renvoie **404** pour ne pas confirmer l'existence d'une commande. Connecter un compte efface l'accès invité de la session (`ClearGuestOrderAccessSubscriber`).
- **URL signées** : le suivi invité (`/{_locale}/commande/{id}/suivi`) est vérifié par `#[IsSignatureValid]` ; le lien (`OrderTrackingUrlGenerator`) expire après 7 jours.
- **Limiteurs** (`config/packages/rate_limiter.yaml`) : inscription 5 par 15 min ; checkout 10 par 15 min et par IP ; checkout 3 par heure et par email.
- **Hôtes** : `framework.trusted_hosts` lu dans `TRUSTED_HOSTS` (défaut `localhost` et `127.0.0.1`).
- **Uploads** : images JPEG, PNG ou WebP, 2 Mo maximum, 4000 px de côté maximum ; aucune suppression de fichier depuis le back-office (ADR 0004 § 4).

## Emails

- Expéditeur : `app.mailer.from` (« Souffle & Anche »). Gabarits : `templates/emails/order_confirmation.*` (langue de la requête) et `order_shipped.*` (bilingue, composé de `_order_shipped_part.*` par langue). Textes dans `translations/emails+intl-icu.*.yaml`.
- **Dev et test** : `SendEmailMessage` routé en `sync` (`config/packages/messenger.yaml`). Les emails arrivent tout de suite dans Mailpit.
- **Hors dev et test** (préproduction, production) : routage `async` sur le transport Doctrine. Le message est écrit dans la même transaction que le changement de statut, puis consommé par `messenger:consume async`. Un transport non Doctrine enverrait le message avant le commit : à éviter.

## Paiement et extensibilité

`PaymentGatewayInterface::startPayment(Order): string` renvoie l'URL de paiement. L'implémentation factice (`FakePaymentGateway`, `#[AsAlias]`) renvoie vers `FakePaymentController`. Les contrôleurs ne dépendent que de l'interface, et le résultat est toujours traité par `PaymentProcessor`. Pour brancher Stripe (mode test, composant `Webhook`), il suffit d'ajouter une implémentation et de changer l'alias, sans modifier les contrôleurs. Le traitement du webhook et le remboursement côté passerelle ne sont pas encore écrits. Les URL de retour doivent être générées dans la locale courante, et le webhook déclaré hors préfixe de langue.

## Limites connues

- La passerelle factice est active dans **tous** les environnements (bandeau « Mode démonstration » sur la page de paiement, mention « Boutique de démonstration » dans le pied de page). À conditionner avant toute mise en production réelle.
- Commandes `pending_payment` sans expiration automatique.
- Vérification d'email à l'inscription non faite ; l'inscription révèle l'existence d'un email (limitée par le limiteur).
- Traduction : les textes anglais n'ont pas encore été relus par un humain (ADR 0006 § 10). Une URL non routée sous un préfixe (ex. `/en/catalogue/pas-un-uuid`) affiche une page d'erreur en français. Les slugs restent en français, et les données en base aussi.
- CI : workflow `.github/workflows/ci.yml`, décrit dans [github-actions.md](../devops/github-actions.md). Il n'a pas encore été exécuté sur GitHub : à vérifier au premier push.

## Décisions d'architecture

| ADR | Sujet |
|---|---|
| [0001](decisions/0001-modele-de-donnees.md) | Modèle de données, UUIDv7, montants en centimes, statut écrit par le workflow |
| [0002](decisions/0002-marque-tva-livraison-invite.md) | Marque, TVA par ligne, adresse et frais de port, commande en invité |
| [0003](decisions/0003-panier-checkout-workflow.md) | Panier en session, composants Live, checkout, workflow, accès invité |
| [0004](decisions/0004-back-office.md) | Back-office EasyAdmin : accès, transitions, stock, images, suppressions |
| [0005](decisions/0005-integration-design.md) | Intégration du design « Aperture Winds » : CSS maison, zéro JS, recherche et tri côté serveur |
| [0006](decisions/0006-traduction-anglais.md) | Traduction anglaise : préfixe `/{_locale}`, domaines ICU, emails, sélecteur de langue |
