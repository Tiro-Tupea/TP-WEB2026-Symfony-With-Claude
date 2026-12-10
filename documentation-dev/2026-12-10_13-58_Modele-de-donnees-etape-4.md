# Modèle de données (étape 4)

- **Date** : 2026-12-10 13:58
- **Branche** : features/06-data

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, questions à l'utilisateur (catégorie, livraison, TVA, marque, invité, pays, port), rédaction de la fiche et du point de reprise |
| architecte | opus | Conception du schéma initial (ADR 0001, `database-schema.md`) — OK |
| dev-symfony | sonnet | Implémentation des entités User, Category, Product, Order, OrderItem et de l'enum OrderStatus — OK |
| migrations | sonnet | Première migration initiale générée, relue, appliquée, réversibilité vérifiée — OK (remplacée ensuite) |
| architecte | opus | Amendement du schéma : marque, TVA, livraison, commande en invité (ADR 0002) — OK |
| architecte | opus | Passage aux valeurs belges (TVA 21/12/6/0 %, livraison BE, port 9,90 € gratuit dès 300 €) — OK |
| dev-symfony | sonnet | Implémentation de Brand, VatRate, Vat, Address et des modifications de Product, OrderItem, Order — OK |
| migrations | sonnet | Annulation et suppression de la première migration, génération d'une migration initiale unique, relecture SQL, application, réversibilité, test d'hydratation de `Address` — OK |
| verificateur | haiku | Lints, PHPUnit, `schema:validate`, `migrations:status`, contrôles grep — OK |

**Échecs et reprises** : aucun échec. La première migration (`Version20261210125103`) a été annulée et supprimée après l'amendement du schéma (rien n'étant committé) au profit d'une migration initiale unique.

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé
- `docs/architecture/decisions/0002-marque-tva-livraison-invite.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Enum/VatRate.php` — créé
- `src/Pricing/Vat.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Brand.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Entity/Embeddable/Address.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/BrandRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `migrations/Version20261210125720.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-10_13-58_Modele-de-donnees-etape-4.md` — créé

## Résumé des changements

- Entités `User`, `Category`, `Brand`, `Product`, `Order` (table `customer_order`), `OrderItem`, embeddable `Address` ; UUIDv7 généré au constructeur sur toutes les entités.
- Montants en centimes `int` `UNSIGNED`, aucun float ; prix TTC ; TVA par produit (enum `VatRate`, taux belges, défaut 21 %), extraite par ligne en arithmétique entière (`App\Pricing\Vat`).
- `OrderItem` : snapshot immuable (nom, marque, image, prix unitaire, taux, TVA), aucun setter, `product_id` en `SET NULL`.
- `Order` : pas de `setStatus()`, statut écrit uniquement par le futur workflow (`getMarking`/`setMarking` `@internal`) ; totaux HT/TVA/TTC, frais de port (`applyShipping()`), adresse de livraison en snapshot, commande en invité (`customer` nullable `SET NULL`, coordonnées copiées).
- Migration initiale unique `Version20261210125720`, réversible.
- Documentation : schéma BDD (Mermaid) et ADR 0001 / 0002.

## Raison

Étape 4 de `PLAN.md` et CLAUDE.md §4.1 ; décisions de l'utilisateur du 2026-12-10 : entité `Category`, marque facultative, TVA, livraison, commande en invité, pays de référence Belgique, port 9,90 € gratuit dès 300 €.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml`, `doctrine:schema:validate`, `doctrine:migrations:status` OK ; `declare(strict_types=1)` partout, aucun type `float`, aucun `setStatus(`. Réserve : PHPUnit ne contient encore aucun test (« No tests executed »). Hydratation de l'embeddable `Address` vérifiée manuellement par l'agent `migrations` (script hors dépôt, données nettoyées).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Décisions » (lignes de l'architecte), « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
feat: modèle de données (marques, catégories, produits, commandes, TVA belge, livraison, invité)
```
