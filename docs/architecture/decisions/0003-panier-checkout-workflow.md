# 0003 — Panier, checkout et workflow `order_process`

- **Date** : 2026-12-11
- **Statut** : accepté
- **Périmètre** : étapes 8 (panier Symfony UX Live) et 9 (checkout, workflow `order_process`) du `PLAN.md`, implémentées d'un seul tenant par `dev-symfony`.
- **S'appuie sur** : [ADR 0001](0001-modele-de-donnees.md) (marking store `method`, snapshot `OrderItem`), [ADR 0002](0002-marque-tva-livraison-invite.md) (TVA, adresse BE, port configuré, invité).

## Contexte

Le modèle est prêt : `Order` (référence `CMD-YYYYMMDD-XXXXXX`, adresse embarquée obligatoire au constructeur, `addItem()` et `applyShipping()` autorisés à l'état `cart` seulement, `getMarking(): OrderStatus` / `setMarking(OrderStatus, array)` `@internal`), `OrderItem` (snapshot), `Product` (stock, `isActive`, `decreaseStock()`), `config/packages/workflow.yaml` vide (`workflows: null`). Rien n'existe pour le panier.

Contraintes : panier en session via `App\Service\CartService` (paires `[uuid => quantité]`), affichage et modification uniquement par des `#[AsLiveComponent]` (aucun `fetch()` manuel), statut modifié uniquement par des transitions, montants `int` en centimes, contrôleurs maigres, DTO `readonly` validés.

Vérifications faites dans `vendor/` (Symfony 7.4, UX 3.8) :
- `Symfony\Component\Workflow\MarkingStore\MethodMarkingStore` (7.4) convertit une `BackedEnum` renvoyée par `getMarking()` en sa valeur, et appelle `setMarking($type::from($valeur), $context)` si le premier paramètre est typé `BackedEnum`. **L'entité `Order` n'a donc pas à changer.**
- La configuration `framework.workflows` accepte `places: 'App\Enum\OrderStatus::*'` (glob sur les constantes ; les cas d'enum sont normalisés en valeurs) et des `BackedEnum` (`!php/enum`) dans `initial_marking`, `from` et `to`. `lint:yaml` parse toujours avec `PARSE_CONSTANT`, donc `!php/enum` passe sans `--parse-tags`.
- `symfony/ux-live-component` 3.x a **supprimé** l'option `csrf` de `#[AsLiveComponent]` : la protection repose sur les en-têtes obligatoires `Accept: application/vnd.live-component+html` et `X-Requested-With` (non envoyables en cross-origin sans pré-vol CORS) et sur le cookie de session `SameSite=Lax`.
- `#[IsSignatureValid]` (HttpKernel 7.4) et `UriSigner::sign($uri, $expiration)` sont disponibles.
- Les UUID sont stockés en `BINARY(16)` (MariaDB).

## Décision

### 1. `App\Service\CartService` (étape 8)

```php
final class CartService
{
    public const MAX_QUANTITY_PER_LINE = 10;
    public const MAX_LINES = 30;
    private const SESSION_KEY = 'cart';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
        private readonly ShippingCostCalculator $shipping,
    ) {}

    /** Ajoute (cumule) ; renvoie la quantité effective de la ligne. @throws CartException */
    public function add(Product $product, int $quantity = 1): int;
    /** Fixe la quantité ; <= 0 retire la ligne ; renvoie la quantité effective (0 si retirée). @throws CartException */
    public function setQuantity(string $productId, int $quantity): int;
    public function remove(string $productId): void;
    public function clear(): void;
    /** Nombre d'articles (somme des quantités), sans requête SQL : pour le badge. */
    public function itemCount(): int;
    public function isEmpty(): bool;
    /** @return array<string, int> uuid RFC 4122 => quantité, tel que stocké */
    public function getQuantities(): array;
    /** Charge les produits (1 requête), normalise le panier en session, calcule les montants. */
    public function getSummary(): CartSummary;
}
```

Règles :
- **Clés** : UUID au format RFC 4122 minuscule (`$product->getId()->toRfc4122()`). Tout identifiant reçu en chaîne est validé par `Uuid::isValid()` puis normalisé ; un identifiant invalide est ignoré (`remove`) ou lève `CartException` (`setQuantity`).
- **Bornes** : quantité minimale 1 ; maximale **`min(MAX_QUANTITY_PER_LINE, stock)`** ; au plus `MAX_LINES` lignes (protège la taille de la session). Une demande au-delà est **plafonnée silencieusement** : la méthode renvoie la quantité effective et le composant compare avec la demande pour afficher « Quantité limitée à N (stock disponible) ».
- **Produit indisponible** (inactif, stock 0, introuvable) : `add()` / `setQuantity()` lèvent `App\Service\CartException` (`\DomainException`, message français affichable) et ne modifient rien. Panier plein : même exception.
- **Purge et normalisation** dans `getSummary()` : les lignes dont le produit a disparu, est inactif ou en rupture sont retirées ; les quantités supérieures au stock sont ramenées au stock ; la session est réécrite si quelque chose a changé et chaque correction produit un message dans `CartSummary::$notices`. `getSummary()` est donc **la** lecture de référence (page panier, checkout) ; le badge se contente d'`itemCount()`.
- **Aucune réservation ni décrémentation de stock** au panier.
- **Pas de session pour les visiteurs qui n'ont rien fait** : toute lecture commence par
  `if (!$request->hasPreviousSession() && !$session->isStarted()) { return []; }` — le badge du header (rendu sur toutes les pages) ne doit pas démarrer de session ni poser de cookie (cohérent avec le CSRF stateless de l'étape 7). Seule une écriture (`add`) démarre la session.
- **Prix** : jamais stockés en session ; toujours relus depuis `Product` (prix TTC courant).
- Connexion : la migration de session conserve le panier. Déconnexion : la session est invalidée, le panier est perdu (accepté).
- `ProductRepository` gagne `findActiveByIds(list<Uuid> $ids): array<string, Product>` (indexé par RFC 4122, `category` et `brand` joints), paramètre lié avec `array_map(static fn (Uuid $id): string => $id->toBinary(), $ids)` et `ArrayParameterType::BINARY`.

DTO de lecture (`App\Dto\Cart\`, `final readonly class`) :

```php
final readonly class CartLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
        public int $unitPriceInCents,   // TTC courant
        public int $lineTotalInCents,   // unitPrice × quantity
        public int $maxQuantity,        // min(MAX_QUANTITY_PER_LINE, stock)
    ) {}
}

final readonly class CartSummary
{
    /** @param list<CartLine> $lines @param list<string> $notices */
    public function __construct(
        public array $lines,
        public int $itemCount,
        public int $subtotalInCents,
        public ShippingQuote $shipping,   // port 0 si panier vide
        public int $totalInCents,         // sous-total + port
        public array $notices = [],
    ) {}

    public function isEmpty(): bool;
}
```

Pas de ventilation de TVA dans le panier (affichage « prix TTC ») : la TVA exacte est calculée par ligne par `OrderItem` à la création de la commande.

### 2. Composants Live (étape 8)

Namespace `App\Twig\Components\` (déjà configuré), templates `templates/components/<NomDeClasse>.html.twig`, noms de composant = noms de classe (par défaut).

| Classe | Rôle | État | Actions |
|---|---|---|---|
| `AddToCartButtonComponent` | Bouton de la fiche produit | `#[LiveProp] public Product $product` (non modifiable : hydraté par id, signé) ; `#[LiveProp(writable: true)] public int $quantity = 1` ; propriétés non-Live `?string $feedback`, `bool $success` | `#[LiveAction] add(CartService $cart)` : appelle `add($this->product, $this->quantity)`, renseigne le message (succès, quantité plafonnée ou `CartException`), remet `quantity` à 1, `emit('cart:updated')` |
| `CartLiveComponent` | Contenu de la page `/panier` | aucune `LiveProp` ; `getSummary(): CartSummary` lu dans le template via `computed.summary` (un seul calcul par rendu) | `increment(#[LiveArg] string $productId)`, `decrement(#[LiveArg] string $productId)` (via `setQuantity(id, courant ± 1)`), `remove(#[LiveArg] string $productId)`, `clear()` ; chacune intercepte `CartException` (message affiché) et fait `emit('cart:updated')` |
| `CartBadgeComponent` | Compteur du header | aucune `LiveProp` ; `getCount(): int` (`CartService::itemCount()`) | `#[LiveListener('cart:updated')] refresh(): void` (corps vide : provoque le re-rendu) |

- Les deux composants émetteurs utilisent `ComponentToolsTrait` et `DefaultActionTrait`.
- Quantités dans le panier : boutons − / + (− désactivé à 1, + désactivé à `maxQuantity`) et « Retirer » ; pas de champ libre (évite un `data-model` sur un tableau indexé par UUID). Sur la fiche produit, un `<input type="number" min="1" max="{{ maxQuantity }}" data-model="quantity">`.
- Bouton désactivé et libellé « Rupture de stock » si `stock = 0` ou produit inactif (vérifié aussi côté serveur).
- **CSRF** : rien à ajouter (cf. Contexte) ; ne pas réintroduire de jeton manuel.
- `templates/product/show.html.twig` : `<twig:AddToCartButtonComponent :product="product" />` à l'emplacement réservé. La carte produit du catalogue n'a pas de bouton (elle est un lien ; évite un composant par carte).
- `templates/base.html.twig` : lien « Panier » + `<twig:CartBadgeComponent />` dans `.user-nav`.
- Page `GET /panier` : `App\Controller\CartController::index()`, route `app_cart`, template `templates/cart/index.html.twig` qui n'embarque que `<twig:CartLiveComponent />` ; le composant affiche les lignes (miniature `product_thumbnail`, nom lié à la fiche, prix unitaire et total de ligne via `|price`), les `notices`, le sous-total, le port (« offert », ou montant + « plus que X pour la livraison offerte »), le total et le lien « Commander » vers `app_checkout` (absent si panier vide).
- Sans JavaScript, le panier n'est pas modifiable (accepté : Live Components imposés).

### 3. `App\Service\ShippingCostCalculator` (étape 9, utilisé dès l'étape 8)

Paramètres dans `config/services.yaml` :

```yaml
parameters:
    app.shipping.flat_fee_in_cents: 990
    app.shipping.free_threshold_in_cents: 30000   # null = pas de seuil
    app.shipping.vat_rate_basis_points: 2100
```

```php
final readonly class ShippingCostCalculator
{
    public function __construct(
        #[Autowire('%app.shipping.flat_fee_in_cents%')] private int $flatFeeInCents,
        #[Autowire('%app.shipping.free_threshold_in_cents%')] private ?int $freeThresholdInCents,
        #[Autowire('%app.shipping.vat_rate_basis_points%')] private int $vatRateBasisPoints,
    ) {} // valide : montants >= 0, taux 0..10000, sinon \InvalidArgumentException

    public function quote(int $subtotalInCents): ShippingQuote;
    /** Calcule sur le sous-total de la commande puis appelle Order::applyShipping(). */
    public function applyTo(Order $order): void;
}

// App\Dto\ShippingQuote
final readonly class ShippingQuote
{
    public function __construct(
        public int $feeInCents,
        public int $vatRateBasisPoints,
        public bool $isFree,
        public ?int $remainingForFreeShippingInCents, // null si gratuit ou pas de seuil
    ) {}
}
```

Règle : `fee = (seuil !== null && sousTotal >= seuil) ? 0 : forfait`. `quote()` lève `\InvalidArgumentException` si le sous-total est négatif. Panier vide : `CartService::getSummary()` n'appelle pas le calculateur et utilise `ShippingQuote::none()` (fabrique statique : `0`, taux `0`, `isFree: false`, `remaining: null`) ; le template n'affiche aucune ligne de port quand `summary.isEmpty`.

### 4. Workflow `order_process` (étape 9)

`config/packages/workflow.yaml` :

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            marking_store:
                type: method
                property: marking
            supports:
                - App\Entity\Order
            initial_marking: !php/enum App\Enum\OrderStatus::Cart
            places: 'App\Enum\OrderStatus::*'
            transitions:
                submit:
                    guard: "is_valid(subject, ['Default', 'checkout'])"
                    from: !php/enum App\Enum\OrderStatus::Cart
                    to: !php/enum App\Enum\OrderStatus::PendingPayment
                pay:
                    from: !php/enum App\Enum\OrderStatus::PendingPayment
                    to: !php/enum App\Enum\OrderStatus::Paid
                ship:
                    from: !php/enum App\Enum\OrderStatus::Paid
                    to: !php/enum App\Enum\OrderStatus::Shipped
                cancel:
                    from: [!php/enum App\Enum\OrderStatus::Cart, !php/enum App\Enum\OrderStatus::PendingPayment]
                    to: !php/enum App\Enum\OrderStatus::Cancelled
                refund:
                    from: [!php/enum App\Enum\OrderStatus::Paid, !php/enum App\Enum\OrderStatus::Shipped]
                    to: !php/enum App\Enum\OrderStatus::Refunded
```

- **Aucune modification de `Order`** : `getMarking(): OrderStatus` et `setMarking(OrderStatus $marking, array $context = [])` fonctionnent tels quels avec le `MethodMarkingStore` 7.4. Pas de `setStatus()`, ni maintenant ni plus tard.
- **Garde de `submit`** : groupes `Default` **et** `checkout` (`Assert\Count(min: 1)` des lignes est dans `checkout` ; `Assert\Valid` sur l'adresse et les lignes ne cascade que les groupes demandés). Repli si `!php/enum` posait problème : valeurs en chaîne (`cart`, `pending_payment`…) — le test de cohérence (§8) couvre ce cas.
- **`cancel`** : depuis `cart` et `pending_payment` uniquement (abandon de paiement à l'étape 10, nettoyage). Une commande payée ne s'« annule » pas : elle se **rembourse** (`refund`, depuis `paid` ou `shipped`). La réintégration du stock au remboursement est à décider à l'étape 10/11 (le stock n'est décrémenté qu'au `pay`).
- Injection : `#[Target('order_process')] WorkflowInterface $orderProcess` (explicite, plutôt que l'alias implicite `$orderProcessStateMachine`).
- Événements : aucun abonné à l'étape 9. L'étape 10 écoutera `workflow.order_process.completed.pay` (stock + email).

### 5. Checkout (étape 9)

**DTO** `App\Dto\CheckoutData` (`final readonly class`, valeurs par défaut `''` comme `RegistrationData`) :

| Champ | Contraintes |
|---|---|
| `email` | `NotBlank`, `Email`, `Length(max: 180)` — groupe `guest` |
| `firstName`, `lastName` | `NotBlank`, `Length(max: 100)` — groupe `guest` |
| `recipientName` | `NotBlank`, `Length(max: 150)` |
| `line1` | `NotBlank`, `Length(max: 255)` |
| `line2` (`?string`) | `Length(max: 255)` |
| `postalCode` | `NotBlank`, `Regex('/^[1-9]\d{3}$/')` (code postal belge, 1000–9999) |
| `city` | `NotBlank`, `Length(max: 100)` |
| `phone` (`?string`) | facultatif ; `Length(max: 30)`, `Regex('/^\+?[0-9 .\/-]{6,30}$/')` |

Pas de champ pays : `toAddress(): Address` passe toujours `'BE'` (seule destination, ADR 0002). Libellé fixe « Pays : Belgique » dans le formulaire.

**Formulaire** `App\Form\CheckoutFormType` (patron Data Mapper de `RegistrationFormType`), option booléenne `include_contact` : les champs email / prénom / nom n'existent que pour un invité ; `validation_groups` = `['Default', 'guest']` si `include_contact`, sinon `['Default']`. CSRF : jeton de formulaire stateless `submit` déjà configuré. Choix du formulaire plutôt que `#[MapRequestPayload]` : rendu Twig des erreurs par champ, CSRF intégré, statut 422 automatique (compatible Turbo).

**Pré-remplissage** d'un client connecté : `recipientName = prénom + nom` ; ses coordonnées ne sont pas saisies (copiées depuis `User` par `Order::forCustomer()`). Pas de carnet d'adresses.

**Contrôleur** `App\Controller\CheckoutController::checkout()`, `GET|POST /commander`, route `app_checkout`, public :
1. `CartSummary` via `CartService::getSummary()` ; panier vide → flash `warning` + redirection `app_cart`.
2. POST valide : limiteur `limiter.checkout` (sliding window, **10 commandes / 15 min / IP**, `config/packages/rate_limiter.yaml`), puis `OrderPlacer::place()`, puis `GuestOrderAccess::grant($order)`, flash `success`, **redirection 303** vers `app_order_show`.
3. `CartChangedException` → flash `warning` avec les messages + redirection `app_cart` ; `EmptyCartException` → idem.
4. Template `templates/checkout/index.html.twig` : formulaire + récapitulatif (lignes, sous-total, port, total) issu du `CartSummary`.

**Service** `App\Service\Checkout\OrderPlacer` :

```php
final class OrderPlacer
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CartService $cart,
        private readonly ProductRepository $products,
        private readonly ShippingCostCalculator $shipping,
        private readonly OrderReferenceGenerator $references,
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
    ) {}

    /** @throws EmptyCartException|CartChangedException */
    public function place(CheckoutData $data, ?User $customer): Order;
}
```

Déroulé :
1. `getQuantities()` ; vide → `EmptyCartException`.
2. **Hors transaction** (lectures) : `findActiveByIds()` ; pour chaque ligne, produit manquant / inactif / `stock < quantité` → message collecté ; s'il y en a, `CartChangedException` (porte `list<string>`) **sans** toucher au panier (la page panier le normalisera).
3. `$this->em->wrapInTransaction(function () { … })` :
   `Order::forCustomer($ref, $customer, $address)` ou `new Order($ref, $data->email, $data->firstName, $data->lastName, $address)` ; `addItem()` pour chaque ligne (snapshot) ; `ShippingCostCalculator::applyTo($order)` ; `persist` ; `$this->orderProcess->apply($order, 'submit')` (lève `NotEnabledTransitionException` si la garde échoue → rollback) ; le `flush` est fait par `wrapInTransaction`.
4. Après le commit seulement : `CartService::clear()`. Renvoie l'`Order` (état `pending_payment`).

Le prix et la TVA figés sont ceux de la base **au moment du `place()`** ; la page de commande qui suit affiche les montants définitifs avant tout paiement.

**Stock : vérification sans verrou à l'étape 9.** Aucune décrémentation n'ayant lieu au checkout, un `PESSIMISTIC_WRITE` ne protégerait rien (deux clients peuvent légitimement commander la dernière pièce ; seul le paiement la consomme). Le verrou est reporté à l'étape 10 : au `pay`, relire les produits avec `LockMode::PESSIMISTIC_WRITE` dans la transaction de paiement et refuser (garde `workflow.order_process.guard.pay` ou erreur métier) si le stock est devenu insuffisant.

**Référence** : `App\Service\Checkout\OrderReferenceGenerator::generate(): string` → `CMD-` + date `Ymd` (fuseau `Europe/Brussels`, via `Psr\Clock\ClockInterface`) + `-` + 6 caractères tirés par `(new \Random\Randomizer())->getBytesFromString('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 6)` (32 symboles sans 0/O/1/I, conforme à la regex `^CMD-\d{8}-[A-Z0-9]{6}$`, ≈ 1,07 × 10⁹ combinaisons par jour). Vérifie `OrderRepository::referenceExists(string)` et retente jusqu'à 5 fois (sinon `\RuntimeException`) ; la contrainte unique `uniq_order_reference` reste le garde-fou final.

### 6. Après le checkout : page de commande et accès invité

- `GET /commande/{id}` (`id` UUID, `requirements: Requirement::UUID`), route `app_order_show`, `App\Controller\OrderController::show(#[MapEntity] Order $order)`, `#[IsGranted('ORDER_VIEW', 'order', statusCode: 404)]` (404 plutôt que 403/redirection vers la connexion : ne confirme pas l'existence d'une commande). Template `templates/order/show.html.twig` : référence, statut (`status.label`), lignes depuis les **snapshots** `OrderItem`, HT / TVA / port / TTC depuis les champs stockés (aucun recalcul), adresse. À l'état `pending_payment` : encart « En attente de paiement » (le bouton de paiement arrive à l'étape 10, qui pourra aussi rediriger directement vers `FakePaymentController` après le checkout).
- **Voter** `App\Security\Voter\OrderVoter` (attribut `ORDER_VIEW`, constante `OrderVoter::VIEW`) accorde si :
  1. l'utilisateur a `ROLE_ADMIN` ;
  2. ou `order.customer` est l'utilisateur connecté (comparaison des `id`) ;
  3. ou l'id de la commande figure dans la session (`App\Security\GuestOrderAccess`, clé `order_access`, liste des 10 dernières commandes passées dans cette session ; méthodes `grant(Order)`, `isGranted(Order): bool`).
- **Accès ultérieur d'un invité : URL signée** `GET /commande/{id}/suivi`, route `app_order_track`, `#[IsSignatureValid]`, même template. Lien produit par `App\Service\Checkout\OrderTrackingUrlGenerator::generate(Order): string` (`UriSigner::sign($urlAbsolue, new \DateInterval('P30D'))`), affiché sur la page de confirmation et destiné à l'email de l'étape 10. Réponse avec `Referrer-Policy: no-referrer`.
  Révisé étape 10 : 7 jours (audit) — `new \DateInterval('P7D')`.
- `/compte` : liste des commandes du client (`OrderRepository::findForCustomer(User $customer, int $limit = 20): list<Order>`, tri `createdAt DESC`), liens vers `app_order_show`.

### 7. Fixtures

À faire **maintenant** (étape 9) :
- `OrderFactory` : suppression des constantes `FRAIS_PORT_FORFAIT`, `SEUIL_PORT_GRATUIT`, `TVA_PORT` ; injection par constructeur (Foundry 2 l'autorise ; appeler `parent::__construct()`) de `ShippingCostCalculator`, `OrderReferenceGenerator` et `#[Target('order_process')] WorkflowInterface` ; la closure d'`instantiateWith` devient non statique. Nouveaux états `soumise()` (applique `submit`) et `annulee()` (`submit` puis `cancel`) via `afterInstantiate` — transitions appliquées par le workflow, jamais en forçant le statut.
- `AppStory` : toutes les commandes de démo passent au moins `submit` (une commande `cart` persistée n'existe pas dans le flux réel) ; une commande invité `annulee()`.
- Commandes `paid` / `shipped` / `refunded` : **reportées à l'étape 10**, pour décider alors si `doctrine:fixtures:load` doit déclencher l'abonné de `completed.pay` (décrémentation, email Mailpit).
- Conséquence : `OrderFactory` n'est plus utilisable sans noyau Symfony démarré ; les tests unitaires du modèle construisent `Order` directement.

### 8. Tests à écrire

Unitaires (`tests/Unit/`) :
- `Service/ShippingCostCalculatorTest` : sous le seuil (990), au seuil exact 30000 (0), au-dessus, seuil `null`, `remainingForFreeShippingInCents`, sous-total négatif, paramètres invalides, `applyTo()` (port et TVA 172 sur la commande).
- `Service/CartServiceTest` (`RequestStack` + `Session(new MockArraySessionStorage())`, `ProductRepository` bouchonné, produits construits en mémoire) : ajout, cumul, plafond `MAX_QUANTITY_PER_LINE`, plafond au stock, produit inactif / stock 0 → `CartException` sans modification, `MAX_LINES`, `setQuantity(0)` retire, id invalide, `remove`, `clear`, `itemCount`, `getSummary()` (sous-total entier, port, purge d'un produit disparu/inactif avec notice, quantité ramenée au stock, session réécrite), aucune session démarrée en lecture sans session précédente.
- `Service/Checkout/OrderReferenceGeneratorTest` : format (regex de `Order`), date via `MockClock`, nouvel essai sur collision, échec après 5 collisions.
- `Dto/CheckoutDataTest` : code postal belge (`1000` ok, `0999`/`10000`/`B-1000` ko), groupe `guest` vs client connecté, téléphone facultatif, `toAddress()` → `BE`.
- `Architecture/GardeStatutTest` : aucun fichier de `src/` (hors `Entity/Order.php`) ne contient `->setMarking(` ni `setStatus(`.

Intégration (`tests/Integration/`, `KernelTestCase`) :
- `Workflow/OrderProcessTest` : les places de la définition = `OrderStatus::cases()` (valeurs), place initiale `cart` ; transitions autorisées et refusées (`pay` depuis `cart`, `ship` depuis `pending_payment`, `cancel` depuis `paid`…) ; `submit` bloqué sur une commande sans ligne (garde `checkout`) ; après `apply`, `getStatus()` renvoie l'enum attendue.
- `Service/Checkout/OrderPlacerTest` : invité et client connecté (`customer` lié, coordonnées copiées) ; snapshot (changer le prix du produit après coup ne modifie pas l'`OrderItem`) ; totaux et port ; état `pending_payment` ; panier vidé ; panier vide → `EmptyCartException` ; stock insuffisant / produit désactivé → `CartChangedException`, aucune commande en base, panier intact ; stock **non** décrémenté.
- `Repository/ProductRepositoryTest` : `findActiveByIds()` (UUID binaires, exclusion des inactifs).

Fonctionnels (`tests/Functional/`, `WebTestCase`) :
- `Controller/CartTest` : `/panier` vide (200, message, pas de lien « Commander ») ; actions Live testées avec `InteractsWithLiveComponents` (`createLiveComponent('AddToCartButtonComponent', ['product' => $p])->call('add')`, puis `CartLiveComponent` `increment` / `remove`) ; une page du catalogue visitée sans panier ne pose pas de cookie de session.
- `Controller/CheckoutTest` : panier vide → redirection `/panier` ; formulaire invité invalide → 422 ; invité valide → 303 vers `/commande/{id}`, commande `pending_payment` en base, page lisible dans la même session, 404 depuis un autre client (nouvelle session) ; client connecté sans champs de contact ; URL signée valide → 200, altérée ou expirée → 404/403 selon `#[IsSignatureValid]` ; un client ne voit pas la commande d'un autre (404) ; admin la voit ; limiteur (vider `cache.rate_limiter` dans `setUp()`).

### 9. Migration

**Aucune migration.** Aucune entité ni colonne ne change (workflow, services, DTO, composants, voter). `doctrine:migrations:diff` ne doit rien produire ; si c'est le cas, c'est une erreur d'implémentation.

## Alternatives écartées

- **Panier persistant en base (entité `Cart` ou `Order` à l'état `cart`)** : contraire au cahier des charges (session, paires `uuid => quantité`) et crée des commandes fantômes à purger. La place `cart` du workflow ne sert qu'à l'objet `Order` transitoire construit dans `OrderPlacer`.
- **Prix stockés en session** : risque de payer un prix périmé ou falsifié ; le prix est toujours relu.
- **Réservation / décrémentation du stock à l'ajout au panier ou au checkout** : bloque du stock pour des paniers abandonnés et exige une expiration ; le cahier des charges place la décrémentation sur `completed.pay`.
- **Verrou pessimiste au checkout** : sans écriture du stock, il ne garantit rien ; il est reporté au paiement (étape 10).
- **Refuser l'ajout au-delà du stock au lieu de plafonner** : moins utile pour le client ; le plafond est explicite dans le message.
- **Badge rafraîchi par Turbo Stream / Mercure ou par un événement JavaScript maison** : infrastructure ou JS manuel en plus ; l'`emit` Live + `#[LiveListener]` est natif et sans `fetch()`.
- **Badge non Live (rendu serveur seul)** : ne se met pas à jour lors d'un ajout depuis la fiche produit.
- **Champ de quantité libre dans le panier** (`data-model` sur un tableau) : plus de cas limites pour peu de valeur ; boutons −/+.
- **`#[MapRequestPayload]` pour le checkout** : pensé pour JSON / API ; rendu des erreurs et CSRF à refaire à la main dans Twig.
- **Modifier `Order` pour un marking en `string`** : inutile, `MethodMarkingStore` 7.4 gère les `BackedEnum` ; le typage fort est conservé.
- **Marking store personnalisé** : déjà écarté par l'ADR 0001.
- **`cancel` depuis `paid`** : mélangerait annulation et remboursement (et réintégration de stock) ; une commande payée passe par `refund`.
- **Accès invité par référence + email** : formulaire supplémentaire, surface d'énumération et de force brute à limiter ; l'URL signée (jeton infalsifiable, expirant, sans secret supplémentaire en base) et l'accès de session couvrent le besoin plus simplement. **Jeton de suivi stocké en base** : migration et gestion de secret en plus pour le même résultat.
- **403 ou redirection vers la connexion pour une commande non autorisée** : confirme l'existence de la commande et envoie l'invité vers une connexion qu'il ne peut pas faire.
- **Référence séquentielle** (`CMD-20261211-000042`) : expose le volume de ventes et est devinable.

## Conséquences

- Nouveaux fichiers : `src/Service/CartService.php`, `src/Service/CartException.php`, `src/Service/ShippingCostCalculator.php`, `src/Dto/Cart/CartLine.php`, `src/Dto/Cart/CartSummary.php`, `src/Dto/ShippingQuote.php`, `src/Dto/CheckoutData.php`, `src/Form/CheckoutFormType.php`, `src/Service/Checkout/OrderPlacer.php`, `src/Service/Checkout/OrderReferenceGenerator.php`, `src/Service/Checkout/OrderTrackingUrlGenerator.php`, `src/Service/Checkout/EmptyCartException.php`, `src/Service/Checkout/CartChangedException.php`, `src/Security/GuestOrderAccess.php`, `src/Security/Voter/OrderVoter.php`, `src/Twig/Components/AddToCartButtonComponent.php`, `src/Twig/Components/CartLiveComponent.php`, `src/Twig/Components/CartBadgeComponent.php`, `src/Controller/CartController.php`, `src/Controller/CheckoutController.php`, `src/Controller/OrderController.php` ; templates `components/AddToCartButtonComponent.html.twig`, `components/CartLiveComponent.html.twig`, `components/CartBadgeComponent.html.twig`, `cart/index.html.twig`, `checkout/index.html.twig`, `order/show.html.twig`.
- Fichiers modifiés : `config/packages/workflow.yaml`, `config/services.yaml` (paramètres `app.shipping.*`), `config/packages/rate_limiter.yaml` (`checkout`), `src/Repository/ProductRepository.php` (`findActiveByIds`), `src/Repository/OrderRepository.php` (`referenceExists`, `findForCustomer`), `src/Controller/AccountController.php` + `templates/account/index.html.twig`, `templates/base.html.twig`, `templates/product/show.html.twig`, `src/Factory/OrderFactory.php`, `src/Story/AppStory.php`, CSS dans `assets/styles/`.
- Inchangés : entités, enum, migrations.
- Vérifications : `workflow:dump order_process`, `lint:container`, `lint:yaml config/`, `lint:twig templates/`, `doctrine:migrations:diff` (vide), `doctrine:fixtures:load -n`, `bin/phpunit`.
- Étape 10 : verrou pessimiste et contrôle du stock au `pay`, abonné `completed.pay`, bouton de paiement sur la page de commande, lien signé dans l'email, fixtures `paid` / `shipped` / `refunded`, politique de stock au `refund`.
- Préproduction : le limiteur `checkout` par IP dépend aussi de `trusted_proxies` (point ouvert existant).
