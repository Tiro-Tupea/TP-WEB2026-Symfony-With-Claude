# Schéma de la base de données

Boutique belge d'instruments à vent (sandbox e-commerce Symfony 7.4 LTS, MariaDB 11.4, Doctrine ORM 3).
Décisions structurantes : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md), [ADR 0002 — Marque, TVA, livraison et commande en invité](decisions/0002-marque-tva-livraison-invite.md), [ADR 0003 — Panier, checkout et workflow](decisions/0003-panier-checkout-workflow.md), [ADR 0004 — Back-office](decisions/0004-back-office.md).

## Vue d'ensemble

Six entités et un objet de valeur dans `src/Entity/`, deux énumérations dans `src/Enum/`, une fonction de calcul dans `src/Pricing/` :

| Élément | Table | Rôle |
|---|---|---|
| `User` | `user` | Compte client ou administrateur (security-bundle). Facultatif pour commander. |
| `Category` | `category` | Famille d'instruments (ex. Bois, Cuivres, Anches libres, Accessoires, Partitions). |
| `Brand` | `brand` | Marque / fabricant (ex. Yamaha, Buffet Crampon, Selmer, Vandoren). |
| `Product` | `product` | Instrument ou accessoire vendu, avec image (Vich), stock, marque et taux de TVA. |
| `Order` | `customer_order` | Commande d'un client connecté **ou d'un invité** ; statut piloté par le workflow `order_process`. |
| `OrderItem` | `order_item` | Ligne de commande : **snapshot immuable** du produit au moment de l'achat. |
| `Embeddable\Address` | (colonnes `shipping_*` de `customer_order`) | Adresse de livraison figée sur la commande. |
| `OrderStatus` (enum) | — | `BackedEnum` string des états de la commande. |
| `VatRate` (enum) | — | `BackedEnum` int des taux de TVA en points de base. |
| `Pricing\Vat` | — | Extraction entière de la TVA d'un montant TTC (règle d'arrondi unique). |

`order` étant un mot réservé SQL, la table de `Order` s'appelle `customer_order`.

**Migration** : une seule migration, `Version20261210125720` (schéma initial), qui crée aussi la table technique `messenger_messages` (transport Doctrine de Messenger, hors entités). `doctrine:schema:validate` confirme que le mapping et la base sont synchronisés.

## Conventions communes

- **Clés primaires** : UUIDv7 (`Symfony\Component\Uid\Uuid::v7()`) sur **toutes** les entités, type Doctrine `uuid` (`BINARY(16)` sous MariaDB, cf. migration). L'identifiant est généré **dans le constructeur** (disponible avant le `persist`).
- **Montants** : entiers en **centimes** (`int`, colonne `INT UNSIGNED`). Jamais de `float` ni de `DECIMAL`.
- **Prix TTC** : tous les prix saisis (`Product.priceInCents`) et les frais de port sont **TTC**. La TVA en est extraite (voir « Règles de calcul »).
- **Taux de TVA** : entiers en **points de base** (`2100` = 21,00 %, `600` = 6,00 %) — taux belges, colonne `SMALLINT UNSIGNED`.
- **Dates** : `\DateTimeImmutable`, type Doctrine `datetime_immutable`. `createdAt` fixé dans le constructeur, sans setter ; `updatedAt` mis à jour par `#[ORM\PreUpdate]` (et par `setImageFile()` pour `Product`).
- **Images** : seul le nom de fichier est stocké (`VARCHAR(255)`), jamais de BLOB. Fichiers dans `public/uploads/products/` (mapping Vich `products`).
- **Suppressions** : aucune suppression ne doit faire disparaître une commande. Les commandes sont des archives ; tout ce qu'il faut pour les lire (produit, marque, prix, TVA, coordonnées, adresse) y est copié.

## Tables

### `user`

| Champ PHP | Type PHP | Colonne / type Doctrine | Null | Contraintes | Validation |
|---|---|---|---|---|---|
| `id` | `Uuid` | `id` `uuid` | non | PK | — |
| `email` | `string` | `email` `string(180)` | non | **unique** (`uniq_user_email`) | `NotBlank`, `Email`, `Length(max: 180)`, `UniqueEntity('email')` |
| `roles` | `list<string>` | `roles` `json` | non | — | — |
| `password` | `string` | `password` `string(255)` | non | hash uniquement | — (le mot de passe en clair est validé dans le DTO / formulaire d'inscription, étape 7) |
| `firstName` | `string` | `first_name` `string(100)` | non | — | `NotBlank`, `Length(max: 100)` |
| `lastName` | `string` | `last_name` `string(100)` | non | — | `NotBlank`, `Length(max: 100)` |
| `createdAt` | `DateTimeImmutable` | `created_at` `datetime_immutable` | non | — | — |

`getRoles()` ajoute toujours `ROLE_USER`. `getUserIdentifier()` renvoie l'email.

### `category`

| Champ PHP | Type PHP | Colonne / type Doctrine | Null | Contraintes | Validation |
|---|---|---|---|---|---|
| `id` | `Uuid` | `id` `uuid` | non | PK | — |
| `name` | `string` | `name` `string(100)` | non | **unique** (`uniq_category_name`) | `NotBlank`, `Length(max: 100)`, `UniqueEntity('name')` |
| `slug` | `string` | `slug` `string(120)` | non | **unique** (`uniq_category_slug`) | `NotBlank`, `Length(max: 120)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')`, `UniqueEntity('slug')` |
| `description` | `?string` | `description` `text` | oui | — | `Length(max: 2000)` |
| `createdAt` | `DateTimeImmutable` | `created_at` `datetime_immutable` | non | — | — |
| `updatedAt` | `DateTimeImmutable` | `updated_at` `datetime_immutable` | non | — | — |

Le slug est saisi explicitement (EasyAdmin `SlugField` dans les CRUD, Foundry pour les fixtures) : pas de génération automatique côté entité.

### `brand`

| Champ PHP | Type PHP | Colonne / type Doctrine | Null | Contraintes | Validation |
|---|---|---|---|---|---|
| `id` | `Uuid` | `id` `uuid` | non | PK | — |
| `name` | `string` | `name` `string(100)` | non | **unique** (`uniq_brand_name`) | `NotBlank`, `Length(max: 100)`, `UniqueEntity('name')` |
| `slug` | `string` | `slug` `string(120)` | non | **unique** (`uniq_brand_slug`) | `NotBlank`, `Length(max: 120)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')`, `UniqueEntity('slug')` |
| `createdAt` | `DateTimeImmutable` | `created_at` `datetime_immutable` | non | — | — |
| `updatedAt` | `DateTimeImmutable` | `updated_at` `datetime_immutable` | non | — | — |

Même conventions que `category` (slug saisi, `__toString()` renvoie le nom pour EasyAdmin).

### `product`

| Champ PHP | Type PHP | Colonne / type Doctrine | Null | Contraintes | Validation |
|---|---|---|---|---|---|
| `id` | `Uuid` | `id` `uuid` | non | PK | — |
| `category` | `Category` | `category_id` (FK) | non | `ON DELETE RESTRICT`, index | `NotNull` |
| `brand` | `?Brand` | `brand_id` (FK) | **oui** | `ON DELETE RESTRICT`, index | — (accessoire générique possible) |
| `name` | `string` | `name` `string(150)` | non | — | `NotBlank`, `Length(max: 150)` |
| `description` | `?string` | `description` `text` | oui | — | `Length(max: 5000)` |
| `priceInCents` | `int` | `price_in_cents` `integer` unsigned | non | **TTC** | `NotNull`, `Positive` |
| `vatRate` | `VatRate` | `vat_rate` `smallint` unsigned + `enumType`, défaut `2100` | non | — | `NotNull` |
| `stock` | `int` | `stock` `integer` unsigned, défaut `0` | non | — | `NotNull`, `PositiveOrZero` |
| `isActive` | `bool` | `is_active` `boolean`, défaut `true` | non | index | — |
| `imageFilename` | `?string` | `image_filename` `string(255)` | oui | — | `Length(max: 255)` |
| `imageFile` | `?File` | **non mappé** (Vich `products`) | — | — | `Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])` |
| `createdAt` | `DateTimeImmutable` | `created_at` `datetime_immutable` | non | — | — |
| `updatedAt` | `DateTimeImmutable` | `updated_at` `datetime_immutable` | non | — | — |

Index : `idx_product_category` (`category_id`), `idx_product_brand` (`brand_id`), `idx_product_active` (`is_active`).
`updatedAt` est modifié dans `setImageFile()` dès qu'un fichier est fourni : sans cela, Doctrine ne détecte aucun changement et Vich ne déplace pas le fichier.

### `customer_order`

| Champ PHP | Type PHP | Colonne / type Doctrine | Null | Contraintes | Validation |
|---|---|---|---|---|---|
| `id` | `Uuid` | `id` `uuid` | non | PK | — |
| `reference` | `string` | `reference` `string(20)` | non | **unique** (`uniq_order_reference`) | `NotBlank`, `Regex('/^CMD-\d{8}-[A-Z0-9]{6}$/')` |
| `customer` | `?User` | `customer_id` (FK) | **oui** (invité) | `ON DELETE SET NULL`, index composite | — |
| `customerEmail` | `string` | `customer_email` `string(180)` | non | snapshot, index | `NotBlank`, `Email`, `Length(max: 180)` |
| `customerFirstName` | `string` | `customer_first_name` `string(100)` | non | snapshot | `NotBlank`, `Length(max: 100)` |
| `customerLastName` | `string` | `customer_last_name` `string(100)` | non | snapshot | `NotBlank`, `Length(max: 100)` |
| `shippingAddress` | `Address` | embeddable, colonnes `shipping_*` (voir ci-dessous) | non | snapshot | `Valid` |
| `status` | `OrderStatus` | `status` `string(20)` + `enumType` | non | index, défaut applicatif `cart` | — |
| `items` | `Collection<OrderItem>` | côté inverse (`mappedBy: 'order'`) | — | `cascade: ['persist']`, `orphanRemoval: true` | `Valid`, `Count(min: 1)` (groupe `checkout`) |
| `subtotalInCents` | `int` | `subtotal_in_cents` `integer` unsigned | non | Σ lignes TTC, calculé | `PositiveOrZero` |
| `shippingInCents` | `int` | `shipping_in_cents` `integer` unsigned, défaut `0` | non | port TTC, snapshot | `PositiveOrZero` |
| `shippingVatRateBasisPoints` | `int` | `shipping_vat_rate_basis_points` `smallint` unsigned, défaut `0` | non | snapshot | `Range(min: 0, max: 10000)` |
| `shippingTaxInCents` | `int` | `shipping_tax_in_cents` `integer` unsigned, défaut `0` | non | calculé | `PositiveOrZero` |
| `totalTaxInCents` | `int` | `total_tax_in_cents` `integer` unsigned | non | calculé | `PositiveOrZero` |
| `totalExclTaxInCents` | `int` | `total_excl_tax_in_cents` `integer` unsigned | non | calculé (HT) | `PositiveOrZero` |
| `totalInCents` | `int` | `total_in_cents` `integer` unsigned | non | calculé (TTC) | `PositiveOrZero` |
| `createdAt` | `DateTimeImmutable` | `created_at` `datetime_immutable` | non | — | — |
| `updatedAt` | `DateTimeImmutable` | `updated_at` `datetime_immutable` | non | — | — |

Colonnes de l'embeddable `Address` (`#[ORM\Embedded(class: Address::class, columnPrefix: 'shipping_')]`) :

| Champ PHP | Type PHP | Colonne | Null | Remarque |
|---|---|---|---|---|
| `recipientName` | `string` | `shipping_recipient_name` `string(150)` | non | destinataire (peut différer du client) |
| `line1` | `string` | `shipping_line1` `string(255)` | non | — |
| `line2` | `?string` | `shipping_line2` `string(255)` | oui | complément |
| `postalCode` | `string` | `shipping_postal_code` `string(10)` | non | chaîne (zéros initiaux) |
| `city` | `string` | `shipping_city` `string(100)` | non | — |
| `countryCode` | `string` | `shipping_country_code` `string(2)` fixe (`CHAR(2)`) | non | ISO 3166-1 alpha-2, majuscules, défaut `BE` (seul pays autorisé au checkout) |
| `phone` | `?string` | `shipping_phone` `string(30)` | oui | pour le transporteur |

Index : `idx_order_customer_created` (`customer_id`, `created_at`) pour « Mes commandes », `idx_order_status` (`status`) pour le back-office, `idx_order_customer_email` (`customer_email`) pour retrouver une commande d'invité. Doctrine ajoute aussi `IDX_3B1CE6A39395C3F3` sur `customer_id`, redondant avec le précédent : conservé tel quel.
Référence lisible : `CMD-AAAAMMJJ-XXXXXX` (6 caractères `[A-Z0-9]` aléatoires), fournie au constructeur ; produite par `App\Service\Checkout\OrderReferenceGenerator` (étape 9).

### `order_item`

| Champ PHP | Type PHP | Colonne / type Doctrine | Null | Contraintes | Validation |
|---|---|---|---|---|---|
| `id` | `Uuid` | `id` `uuid` | non | PK | — |
| `order` | `Order` | `order_id` (FK) | non | `ON DELETE CASCADE`, index | — |
| `product` | `?Product` | `product_id` (FK) | **oui** | `ON DELETE SET NULL`, index | — |
| `productName` | `string` | `product_name` `string(150)` | non | snapshot | — |
| `productBrand` | `?string` | `product_brand` `string(100)` | oui | snapshot du nom de la marque | — |
| `productImage` | `?string` | `product_image` `string(255)` | oui | snapshot | — |
| `unitPriceInCents` | `int` | `unit_price_in_cents` `integer` unsigned | non | snapshot, **TTC** | — |
| `vatRateBasisPoints` | `int` | `vat_rate_basis_points` `smallint` unsigned | non | snapshot (int brut, pas l'enum) | — |
| `quantity` | `int` | `quantity` `integer` unsigned | non | — | `Positive` |
| `taxInCents` | `int` | `tax_in_cents` `integer` unsigned | non | TVA de la ligne, calculée à la construction | — |

Aucun setter public : toutes les valeurs sont copiées depuis le `Product` dans le constructeur. Calculés, non stockés : `getLineTotalInCents()` (TTC = prix unitaire × quantité) et `getLineTotalExclTaxInCents()` (TTC − `taxInCents`).

## Énumérations

- `App\Enum\OrderStatus: string` — `Cart = 'cart'`, `PendingPayment = 'pending_payment'`, `Paid = 'paid'`, `Shipped = 'shipped'`, `Cancelled = 'cancelled'`, `Refunded = 'refunded'`. Méthode `label(): string`.
- `App\Enum\VatRate: int` (taux belges) — `Standard = 2100` (21 %), `Intermediate = 1200` (12 %), `Reduced = 600` (6 %, ex. partitions), `Zero = 0` (0 %). Méthode `label(): string` (« 21 % », « 12 % », « 6 % », « 0 % »). Utilisée **uniquement** sur `Product` ; les archives stockent l'entier.

## Relations

| Relation | Cardinalité | Côté propriétaire | onDelete | Cascade / orphanRemoval |
|---|---|---|---|---|
| `Product.category` → `Category` | N:1 | `Product` | `RESTRICT` | aucune |
| `Product.brand` → `Brand` | N:1 (optionnelle) | `Product` | `RESTRICT` | aucune |
| `Order.customer` → `User` | N:1 (optionnelle) | `Order` | `SET NULL` | aucune |
| `Order.items` ↔ `OrderItem.order` | 1:N | `OrderItem` | `CASCADE` (SQL) | `persist` + `orphanRemoval` côté `Order` |
| `OrderItem.product` → `Product` | N:1 (optionnelle) | `OrderItem` | `SET NULL` | aucune |

Pas de côté inverse sur `Category.products`, `Brand.products` ni `User.orders` : les listes passent par les repositories.

## Diagramme

```mermaid
erDiagram
    USER |o--o{ CUSTOMER_ORDER : "passe (SET NULL, invité possible)"
    CATEGORY ||--o{ PRODUCT : "regroupe"
    BRAND |o--o{ PRODUCT : "fabrique"
    CUSTOMER_ORDER ||--|{ ORDER_ITEM : "contient"
    PRODUCT |o--o{ ORDER_ITEM : "référencé par (SET NULL)"

    USER {
        uuid id PK
        varchar email UK
        json roles
        varchar password
        varchar first_name
        varchar last_name
        datetime created_at
    }
    CATEGORY {
        uuid id PK
        varchar name UK
        varchar slug UK
        text description
        datetime created_at
        datetime updated_at
    }
    BRAND {
        uuid id PK
        varchar name UK
        varchar slug UK
        datetime created_at
        datetime updated_at
    }
    PRODUCT {
        uuid id PK
        uuid category_id FK
        uuid brand_id FK "nullable"
        varchar name
        text description
        int price_in_cents "TTC"
        smallint vat_rate "points de base"
        int stock
        boolean is_active
        varchar image_filename
        datetime created_at
        datetime updated_at
    }
    CUSTOMER_ORDER {
        uuid id PK
        varchar reference UK
        uuid customer_id FK "nullable"
        varchar customer_email
        varchar customer_first_name
        varchar customer_last_name
        varchar shipping_recipient_name
        varchar shipping_line1
        varchar shipping_line2
        varchar shipping_postal_code
        varchar shipping_city
        char shipping_country_code
        varchar shipping_phone
        varchar status
        int subtotal_in_cents
        int shipping_in_cents
        smallint shipping_vat_rate_basis_points
        int shipping_tax_in_cents
        int total_tax_in_cents
        int total_excl_tax_in_cents
        int total_in_cents
        datetime created_at
        datetime updated_at
    }
    ORDER_ITEM {
        uuid id PK
        uuid order_id FK
        uuid product_id FK "nullable"
        varchar product_name
        varchar product_brand
        varchar product_image
        int unit_price_in_cents "TTC"
        smallint vat_rate_basis_points
        int quantity
        int tax_in_cents
    }
```

## Règles de calcul (TVA, port, totaux)

Toute l'arithmétique est **entière** ; aucun `float`, aucun `round()` sur flottant.

1. **TVA d'un montant TTC** (`App\Pricing\Vat::extractFromGross(int $grossInCents, int $rateBasisPoints): int`) :
   `tva = intdiv(2 × ttc × taux + (10000 + taux), 2 × (10000 + taux))`
   soit `ttc × taux / (10000 + taux)` arrondi au centime le plus proche, **demi au supérieur**. Exemples à 21 % : `1999` → `347` (346,94) ; `121` → `21` (exact) ; `990` → `172` (171,82) ; `3` → `1` ; `2` → `0`. À 12 % : `14` → `2` (1,5 exactement, demi au supérieur ; aucun cas « demi » exact n'existe à 21 % ni à 6 %). À 6 % : `1999` → `113` (113,15). Taux `0` → `0`. Montant ou taux négatif : `\InvalidArgumentException`.
2. **Par ligne** : `lineTotal = unitPriceInCents × quantity` (TTC) ; `taxInCents = Vat::extractFromGross(lineTotal, vatRateBasisPoints)`, calculé une fois dans le constructeur de `OrderItem` et stocké.
3. **Port** : `shippingTaxInCents = Vat::extractFromGross(shippingInCents, shippingVatRateBasisPoints)`. Le montant du port vient du service `ShippingCostCalculator` (étape 9) : forfait `app.shipping.flat_fee_in_cents` = `990` (9,90 € TTC), gratuit dès `app.shipping.free_threshold_in_cents` = `30000` (300 € de sous-total TTC), TVA du port `app.shipping.vat_rate_basis_points` = `2100` ; la commande n'en garde que le résultat.
4. **Totaux** (méthode privée `Order::recalculateTotals()`, appelée par `addItem()` et `applyShipping()`) :
   - `subtotalInCents = Σ lineTotal`
   - `totalInCents = subtotalInCents + shippingInCents`
   - `totalTaxInCents = Σ taxInCents + shippingTaxInCents`
   - `totalExclTaxInCents = totalInCents − totalTaxInCents`
   Invariant : `totalExclTaxInCents + totalTaxInCents = totalInCents`, au centime, par construction.

## Règles métier

1. **Centimes** : `19,99 €` est stocké `1999`. La conversion pour l'affichage se fait en Twig (filtre de formatage), jamais en base.
2. **Snapshot `OrderItem`** : une ligne copie nom, marque, image, prix unitaire TTC et taux de TVA du produit au moment de l'achat, et stocke sa TVA ; modifier ou supprimer le produit, la marque ou le taux ensuite ne change pas la commande (`product_id` passe à `NULL` en cas de suppression du produit).
3. **Modifications uniquement en état `cart`** : `Order::addItem()` et `Order::applyShipping()` lèvent une `\LogicException` si le statut n'est pas `cart` ; `addItem()` refuse aussi un produit déjà présent. La quantité strictement positive est exigée par la contrainte `Positive` de `OrderItem::$quantity` (validation Symfony du groupe `checkout`), et non par le constructeur. Les totaux sont recalculés à chaque appel.
4. **Commande créée au checkout** : le panier vit en session (`CartService`) ; l'`Order` est construite avec le contact et l'adresse de livraison déjà validés (DTO de checkout, étape 9), puis reçoit ses lignes et son port, avant la première transition du workflow.
5. **Coordonnées toujours copiées** : `customerEmail`, `customerFirstName`, `customerLastName` sont renseignés pour **toute** commande (recopiés depuis `User` si client connecté). Emails et documents utilisent ces champs, jamais `getCustomer()`. `isGuest()` = `customer === null`.
6. **Statut piloté par le workflow** : aucune méthode `setStatus()`. Le statut est lu par `getStatus()` ; il est écrit uniquement par le marking store `method` du workflow `order_process` via `setMarking()` (méthode `@internal`). Voir les ADR 0001 et 0003.
7. **Stock** : entier `>= 0`. `Product::decreaseStock(int $quantity)` lève une exception si le stock est insuffisant ; appelée par le subscriber de `workflow.order_process.completed.pay` (étape 10). `Product::increaseStock(int $quantity)` existe mais aucun abonné ne l'appelle : pas de remise en stock automatique au remboursement (ADR 0004, § 2).
8. **Intégrité des archives** : on ne supprime ni une catégorie ni une marque utilisées par des produits (`RESTRICT`). Supprimer un compte client détache ses commandes (`SET NULL`) sans les effacer. Un produit retiré de la vente passe `isActive = false` de préférence à la suppression.
