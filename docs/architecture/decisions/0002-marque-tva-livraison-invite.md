# 0002 — Marque, TVA, livraison et commande en invité

- **Date** : 2026-12-10
- **Statut** : accepté
- **Amende** : [ADR 0001](0001-modele-de-donnees.md) (point 6 : `Order.customer` passe de `RESTRICT` obligatoire à nullable `SET NULL`)

## Contexte

L'ADR 0001 laissait hors du modèle quatre choix produit. Réponses de l'utilisateur (2026-12-10) :

1. la **marque / le fabricant** de l'instrument est à modéliser ;
2. la **TVA** est à modéliser ;
3. l'**adresse de livraison** et les **frais de port** sont à modéliser ;
4. le **compte client n'est pas obligatoire** : la commande en invité doit être possible, avec conservation des coordonnées de l'invité sur la commande.

Invariants maintenus : montants `int` en centimes (aucun `float`, aucun `DECIMAL`), UUIDv7, `OrderItem` immuable, statut modifié uniquement par le workflow `order_process`. Contexte : boutique B2C **belge** (pays de référence choisi par l'utilisateur le 2026-12-10), sandbox, prix affichés TTC.

## Décision

### 1. Marque : entité `Brand`

- Entité `Brand` (`id` UUIDv7, `name` unique, `slug` unique, `createdAt`, `updatedAt`), calquée sur `Category`.
- `Product.brand` : ManyToOne **nullable** (facultative, confirmé par l'utilisateur ; accessoire générique sans marque), `ON DELETE RESTRICT`, index `idx_product_brand`. Pas de côté inverse.
- Snapshot : `OrderItem.productBrand` (`VARCHAR(100)` nullable) copie le nom de la marque à l'achat.

### 2. TVA : prix TTC, taux par produit en points de base, ventilation par ligne

- **Les prix saisis sont TTC** (`Product.priceInCents`, pratique B2C belge) ; la TVA est **extraite** du TTC, jamais ajoutée.
- **Taux en points de base** (`int`, `2100` = 21,00 %). Sur `Product`, le taux est une `BackedEnum` `App\Enum\VatRate: int` aux **taux belges** : `Standard = 2100` (21 %), `Intermediate = 1200` (12 %), `Reduced = 600` (6 %, ex. partitions), `Zero = 0` (0 %). Colonne `SMALLINT UNSIGNED` avec `enumType`, défaut `Standard` (2100). **Par produit** plutôt que global : une boutique d'instruments vend aussi des partitions et méthodes (6 %).
- Sur les archives (`OrderItem.vatRateBasisPoints`, `Order.shippingVatRateBasisPoints`), le taux est stocké en **`int` brut** et non en enum : une archive ne doit pas devenir illisible si un taux disparaît de l'enum.
- **Règle d'arrondi** : TVA d'une ligne = `TTC × taux / (10000 + taux)`, arrondie **au centime le plus proche, demi au supérieur**, calculée **par ligne** (sur `prix unitaire × quantité`), en arithmétique entière uniquement :
  `tva = intdiv(2 × ttc × taux + (10000 + taux), 2 × (10000 + taux))`.
  Exemples (valeurs exactes de la formule) : à 21 %, `1999` → `347` (346,94) ; `121` → `21` (exact) ; `990` (port) → `172` (171,82) ; `3` → `1` ; `2` → `0`. À 12 %, `14` → `2` (1,5 exactement, arrondi au supérieur — à 21 % et 6 % aucun cas « demi » exact n'existe). À 6 %, `1999` → `113` (113,15). À 0 %, toujours `0`.
  HT de la ligne = TTC − TVA. Les totaux de la commande sont des **sommes de lignes** (pas de recalcul global), ce qui garantit `HT + TVA = TTC` au centime.
- Fonction pure `App\Pricing\Vat::extractFromGross(int $grossInCents, int $rateBasisPoints): int` (classe `final`, méthode statique, sans dépendance) appelée par les entités.
- Snapshot `OrderItem` : `vatRateBasisPoints` et `taxInCents` (TVA de la ligne) **stockés** — un changement ultérieur de taux ou de règle d'arrondi ne modifie pas une commande passée.
- `Order` stocke `subtotalInCents` (lignes TTC), `shippingInCents` (TTC), `shippingVatRateBasisPoints`, `shippingTaxInCents`, `totalTaxInCents`, `totalExclTaxInCents`, `totalInCents` (TTC), tous recalculés par l'entité, jamais saisis.

### 3. Livraison : adresse embarquée en snapshot, forfait configuré

- **Embeddable Doctrine `App\Entity\Embeddable\Address`** (propriétés `readonly`, aucun setter) intégré à `Order` avec `columnPrefix: 'shipping_'` : `recipientName`, `line1`, `line2` (nullable), `postalCode`, `city`, `countryCode` (ISO 3166-1 alpha-2, `CHAR(2)`), `phone` (nullable). L'adresse est un **snapshot** : pas d'entité `Address` réutilisable ni de carnet d'adresses.
- L'adresse est **obligatoire et fournie au constructeur** de `Order` : la commande n'est créée qu'au checkout (le panier vit en session via `CartService`), une fois l'adresse saisie. Cela évite un embeddable nullable.
- **Pays de livraison** : **Belgique uniquement** (`BE`) ; `Address::countryCode` vaut `'BE'` par défaut et le DTO de checkout (étape 9) n'accepte que `BE`. Le champ reste générique (ISO alpha-2) pour une ouverture ultérieure.
- **Frais de port** : forfait TTC en centimes, avec seuil de gratuité optionnel, fournis par configuration — `app.shipping.flat_fee_in_cents: 990` (9,90 € TTC), `app.shipping.free_threshold_in_cents: 30000` (gratuit dès 300 € de sous-total TTC ; `null` désactive le seuil), `app.shipping.vat_rate_basis_points: 2100` — et calculés par un service `App\Service\ShippingCostCalculator` (étape 9). La commande n'en garde que le **résultat** (snapshot) via `Order::applyShipping(int $feeInCents, int $vatRateBasisPoints)`, autorisé uniquement à l'état `cart`.
- **TVA sur le port** : un taux unique configuré (21 %). Simplification assumée : en droit belge, le port suit en principe le régime du bien livré (ventilation proportionnelle pour un panier mixte) ; à revoir si le sandbox doit être fiscalement exact.
- Pas d'adresse de facturation (paiement factice) : ajoutable plus tard par un second `#[ORM\Embedded]` (`billing_`).

### 4. Commande en invité : coordonnées toujours copiées sur la commande

- `Order.customer` devient **nullable**, **`ON DELETE SET NULL`** (au lieu de `RESTRICT`).
- **Toute** commande (invité ou client connecté) porte `customerEmail`, `customerFirstName`, `customerLastName`, copiés à la création. Pour un client connecté, ils sont recopiés depuis `User`. Une seule source pour les emails, les factures et le back-office ; `isGuest()` = `customer === null`.
- Conséquence : supprimer un compte (droit à l'effacement) **ne supprime pas** ses commandes (obligation de conservation comptable) ; elles deviennent des commandes « détachées » avec leurs coordonnées figées. L'archive reste intègre, ce qui était le but du `RESTRICT` de l'ADR 0001.
- Index `idx_order_customer_email` (`customer_email`) pour retrouver une commande d'invité.

## Alternatives écartées

- **Marque en simple colonne texte sur `Product`** : saisie libre, doublons orthographiques (« Yamaha » / « YAMAHA »), pas de filtre catalogue fiable. **Marque comme `Category`** : mélange deux axes de navigation indépendants.
- **Prix saisis HT** : contraire à l'affichage B2C ; les prix « ronds » TTC (`1 299,00 €`) deviendraient des TTC à centimes arbitraires.
- **Taux de TVA global unique** : plus simple, mais faux dès qu'une partition ou une méthode est vendue (6 %).
- **Taux stocké en `DECIMAL` ou pourcentage `float`** : interdit par le cahier des charges ; les points de base gardent des entiers exacts (21 % = `2100` ; un taux non entier comme 5,5 % = `550` resterait exact).
- **TVA calculée sur le total de la commande** (et non par ligne) : impossible avec plusieurs taux, et la somme des lignes HT ne retomberait plus sur le HT global.
- **TVA non stockée sur `OrderItem` (recalculée à la volée)** : une évolution de la règle d'arrondi réécrirait silencieusement l'historique.
- **Entité `Address` liée (ManyToOne)** : partage d'une adresse modifiable entre commandes, donc rupture du snapshot ; carnet d'adresses hors périmètre.
- **Adresse en colonnes à plat sur `Order`** : équivalent en base, mais sans objet de valeur réutilisable (facturation future, DTO de checkout).
- **Grille tarifaire (poids, zones, transporteurs)** : complexité sans valeur pour un sandbox ; le forfait configuré suffit et l'interface du calculateur permet de l'étendre.
- **Entité `Guest` séparée ou `User` « fantôme » sans mot de passe** : pollue la table `user` (email unique, sécurité) et complique un éventuel rattachement ultérieur.
- **`customer` en `RESTRICT` conservé** : bloquerait toute suppression de compte ; inutile puisque les coordonnées sont copiées.

## Conséquences

- Nouvelles classes : `Brand` (+ `BrandRepository`), `App\Entity\Embeddable\Address`, `App\Enum\VatRate`, `App\Pricing\Vat`. Signatures modifiées de `Order::__construct()` ; nouvelle méthode `Order::applyShipping()`.
- Migration : rien n'étant committé ni partagé, la session principale a choisi d'**annuler et régénérer une seule migration initiale** intégrant ces ajouts (table `brand`, colonnes `product.brand_id` et `product.vat_rate`, colonnes de snapshot sur `order_item`, adresse, contact et totaux sur `customer_order`, `customer_id` nullable en `SET NULL`).
- Workflow `order_process` : aucune place ni transition modifiée. La transition `cart → pending_payment` (étape 9) devra être gardée par la validation du groupe `checkout` (au moins une ligne).
- L'email de confirmation (subscriber de `workflow.order_process.completed.pay`, étape 10) est envoyé à `Order::getCustomerEmail()`, jamais à `getCustomer()->getEmail()`.
- Étape 9 : DTO de checkout (`readonly class`, contraintes Validator) pour l'adresse et le contact invité ; service `ShippingCostCalculator` ; accès d'un invité à sa commande (référence + email, ou URL signée) à concevoir.
- Les montants affichés en Twig et EasyAdmin doivent présenter HT / TVA / TTC à partir des champs stockés, sans recalcul.
