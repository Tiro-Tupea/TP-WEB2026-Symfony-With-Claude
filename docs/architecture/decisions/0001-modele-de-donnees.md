# 0001 — Modèle de données

- **Date** : 2026-12-10
- **Statut** : accepté — amendé par l'[ADR 0002](0002-marque-tva-livraison-invite.md) (point 6 et dernière conséquence)

## Contexte

L'étape 4 du plan pose le modèle de données de la boutique d'instruments à vent : `User`, `Product`, `Order`, `OrderItem`, enum `OrderStatus`, et — décision de l'utilisateur du 2026-12-10 — une entité `Category` reliée à `Product`. Le cahier des charges impose : UUIDv7 pour `Product`, `Order`, `User` ; montants en centimes `int` ; image stockée par nom de fichier ; `OrderItem` immuable ; statut modifié uniquement par le workflow `order_process` (`state_machine`). Le détail des champs est dans [database-schema.md](../database-schema.md).

## Décision

1. **UUIDv7 sur toutes les entités**, y compris `Category` et `OrderItem` : une seule convention, aucun identifiant séquentiel énumérable (URL publiques, back-office), factories Foundry homogènes. Type Doctrine `uuid`, valeur générée dans le constructeur (`Uuid::v7()`), donc connue avant le `persist`.
2. **Montants en centimes** (`int`, colonnes `INT UNSIGNED`) : `Product.priceInCents`, `OrderItem.unitPriceInCents`, `Order.totalInCents`. Aucun `float`, aucun `DECIMAL`.
3. **`Category`** : entité dédiée (`name` et `slug` uniques, `description`), `Product.category` en ManyToOne obligatoire, `ON DELETE RESTRICT`. Pas de côté inverse.
4. **Snapshot `OrderItem`** : construit uniquement via `Order::addItem(Product, int)` ; copie `productName`, `productImage`, `unitPriceInCents` ; aucun setter public. Référence optionnelle au `Product` en `ON DELETE SET NULL` pour garder un lien de navigation sans bloquer la suppression du produit.
5. **Gestion du statut** : propriété Doctrine `status` typée `OrderStatus` (colonne `VARCHAR(20)` avec `enumType`), initialisée à `OrderStatus::Cart` dans le constructeur. Lecture par `getStatus()`. **Pas de `setStatus()`.** L'écriture passe par le marking store `method` du workflow configuré avec `property: marking` : `Order::getMarking(): OrderStatus` et `Order::setMarking(OrderStatus $marking, array $context = []): void`, marqués `@internal`. Depuis Symfony 7.4, `MethodMarkingStore` convertit lui-même chaîne ↔ `BackedEnum` selon le type du paramètre. Un test de garde vérifie qu'aucun fichier de `src/` n'appelle `->setMarking(`.
6. **Commandes = archives** : `Order.customer` en `ON DELETE RESTRICT` (*remplacé par l'ADR 0002 : `customer` nullable en `SET NULL`, coordonnées copiées sur la commande*) ; `OrderItem.order` en `ON DELETE CASCADE` (SQL) avec `cascade: persist` et `orphanRemoval` côté `Order`.
7. **Table `customer_order`** pour `Order` (`order` est un mot réservé SQL).

## Alternatives écartées

- **Clés entières auto-incrémentées pour `Category` / `OrderItem`** : léger gain de place, mais deux conventions dans le même schéma et des identifiants devinables dans le back-office.
- **Marking store personnalisé écrivant la propriété privée par réflexion** : aucune méthode publique d'écriture, mais code d'infrastructure supplémentaire, réflexion sur des entités potentiellement « lazy » et sortie du chemin standard documenté de Symfony. Le `MethodMarkingStore` natif, gérant les enums en 7.4, plus un test de garde, suffit.
- **`setStatus(OrderStatus)` public utilisé comme méthode du marking store** : contraire à la règle explicite du cahier des charges (le nom invite à l'appel direct).
- **Slug sur `Product`** : le cahier des charges impose des URL produit par UUID ; le slug n'apporterait qu'un gain cosmétique et une contrainte d'unicité de plus.
- **`OrderItem.product` non nul en `RESTRICT`** : empêcherait toute suppression d'un produit déjà vendu ; le snapshot rend la référence inutile à l'intégrité de la commande.
- **Montants en `DECIMAL`** : conversions vers `string` en PHP, risque de retour au `float` ; l'entier en centimes est imposé.

## Conséquences

- Le workflow `order_process` (étape 9) devra être déclaré avec `type: state_machine`, `marking_store: { type: method, property: marking }`, `supports: [App\Entity\Order]`, `initial_marking: cart`.
- `Order::addItem()` refuse tout ajout hors état `cart` : la création de commande (étape 9) ajoute les lignes avant la première transition.
- La décrémentation du stock (étape 10) passe par `Product::decreaseStock()` ; la gestion de la concurrence (verrou pessimiste ou version) sera tranchée à l'étape 10.
- Adresse de livraison, frais de port et TVA ne sont **pas** modélisés : choix produit à trancher ; leur ajout se fera par une migration ultérieure. *Tranché le 2026-12-10 : voir l'ADR 0002 (marque, TVA, livraison, commande en invité).*
