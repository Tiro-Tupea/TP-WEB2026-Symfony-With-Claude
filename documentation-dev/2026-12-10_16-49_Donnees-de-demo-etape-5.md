# Données de démo Foundry (étape 5)

- **Date** : 2026-12-10 16:49
- **Branche** : features/07-demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de la mémoire |
| testeur | sonnet | Factories, story, images de démo, `.gitignore` ; fixtures chargées deux fois sans erreur |
| verificateur | haiku | PHPUnit (aucun test), lints, `schema:validate`, chargement des fixtures, contrôles statiques : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/BrandFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/UserFactory.php` — créé
- `src/Factory/OrderFactory.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `config/packages/zenstruck_foundry.yaml` — modifié
- `.gitignore` — modifié
- `public/uploads/products/demo/anches.png` — créé
- `public/uploads/products/demo/bassons.png` — créé
- `public/uploads/products/demo/becs-embouchures.png` — créé
- `public/uploads/products/demo/clarinettes.png` — créé
- `public/uploads/products/demo/cors.png` — créé
- `public/uploads/products/demo/etuis-accessoires.png` — créé
- `public/uploads/products/demo/flutes-traversieres.png` — créé
- `public/uploads/products/demo/harmonicas-flutes-a-bec.png` — créé
- `public/uploads/products/demo/hautbois.png` — créé
- `public/uploads/products/demo/saxophones.png` — créé
- `public/uploads/products/demo/trombones.png` — créé
- `public/uploads/products/demo/trompettes.png` — créé
- `public/uploads/products/demo/tubas-euphoniums.png` — créé

## Résumé des changements

- Factories Foundry pour `Category`, `Brand`, `Product`, `User` et `Order`. Les slugs sont dérivés du nom. Les prix sont des entiers en centimes, avec une TVA de 2100 par défaut. Les mots de passe sont hachés par le hasher Symfony.
- `OrderFactory` instancie les commandes via le constructeur ou `Order::forCustomer()`, puis ajoute les lignes avec `addItem()`. L'adresse belge vient de faker. Le statut n'est jamais modifié.
- Contenu de `AppStory` :
  - 13 catégories d'instruments à vent et 15 marques ;
  - 40 produits, dont 1 désactivé et des produits en rupture de stock ;
  - 7 utilisateurs (admin, client démo, 5 clients aléatoires) ;
  - 8 commandes, dont 1 en invité.
- Comptes de démo, tous avec le mot de passe `demo1234` : `admin@example.com` (ROLE_ADMIN) et `client@example.com`.
- `AppFixtures` appelle `AppStory::load()`, car `doctrine:fixtures:load` ne lit pas `#[AsFixture]`. La commande `foundry:load-fixtures main` reste utilisable.
- Faker est configuré en locale `fr_BE`.
- Les 13 images PNG de démo (une par catégorie) ont été générées avec GD, sans téléchargement. Elles sont rangées dans `public/uploads/products/demo/`, un dossier versionné grâce à une exception dans `.gitignore`. Les futurs uploads Vich restent ignorés.

## Raison

Étape 5 du PLAN.md : un jeu de démo réaliste pour le catalogue et l'admin. Les factories serviront aussi aux tests PHPUnit.

## Vérification

`verificateur` : **OK**.
- `lint:container`, `lint:twig`, `lint:yaml`, `doctrine:schema:validate` et `doctrine:fixtures:load -n` passent.
- PHPUnit ne trouve aucun test (attendu).
- `strict_types` est présent, aucun montant n'est en `float`, aucun `setStatus()`.
- Les images ne sont pas ignorées par git.

Limite : le verdict repose sur la sortie des commandes, pas sur leurs codes de retour.

Le nombre de `order_item` varie selon les chargements (15 puis 12), car les lignes des commandes aléatoires viennent de faker.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions, Points ouverts.

## Message de commit proposé

```
feat: données de démo Foundry (factories, story, images) pour la boutique d'instruments à vent
```
