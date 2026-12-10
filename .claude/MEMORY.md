# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-10** — Branche `features/09-auth`. Étapes 0 à 6 committées. Étape 7 faite (non committée) : authentification (`/connexion`, `/deconnexion` POST, `/inscription`, `/compte`), rôles, CSRF stateless, throttling, remember-me, limiteur d'inscription ; audit de sécurité passé (0 critique/haute) ; 66 tests verts (3 skips `/admin`). Identifiants de démo : `admin@example.com` / `client@example.com`, mot de passe `demo1234`. Poste macOS : CLI Docker dans `~/.docker/bin` (absente du `PATH` des sessions Claude Code : préfixer les commandes). Prochaine étape : étape 8 (panier).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [x] Concevoir et implémenter le modèle de données (étape 4)
- [x] Données de démo Foundry (étape 5)
- [x] Catalogue public (étape 6)
- [x] Authentification (étape 7)
- [ ] Enrichir `AppStory` avec des commandes payées / expédiées / annulées une fois le workflow `order_process` en place
- [ ] Écrire les tests du modèle (Vat, Order, OrderItem, Address, intégration Doctrine) — agent `testeur` (cas listés dans l'ADR 0002)
- [ ] Rédiger `docs/devops/docker-setup.md` (y documenter le script d'init `docker/mariadb/init/` et le `GRANT` manuel sur un volume existant) et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Recette Docker de Flex désactivée (`extra.symfony.docker: false`) : `compose.yaml` et `docker/` maintenus à la main font foi. `APP_SECRET` vide dans `.env`, placeholder de dev dans `.env.dev`, vraie valeur par variable d'environnement ou secrets Symfony hors dev (2026-12-10).
- Famille d'instruments : **instruments à vent** ; public cible : **passionnés d'instruments à vent** ; langue de traduction : **anglais** (2026-12-10).
- LiipImagine : driver `gd` (imagick absent de l'image PHP) (2026-12-10).
- Modèle de données (ADR 0001, `docs/architecture/database-schema.md`) : entités `User`, `Category` (ManyToOne obligatoire depuis `Product`, `RESTRICT`), `Product`, `Order` (table `customer_order`), `OrderItem` ; UUIDv7 sur toutes les entités, généré dans le constructeur ; montants `int` en centimes `UNSIGNED` (2026-12-10).
- Statut de commande : propriété `status` (`OrderStatus`, `enumType`), sans `setStatus()` ; écriture uniquement par le workflow via `getMarking()`/`setMarking(OrderStatus, array)` `@internal` (marking store `method`, `property: marking`) + test de garde (2026-12-10).
- `OrderItem` : snapshot sans setter, créé par `Order::addItem()` (état `cart` seulement) ; `product_id` nullable `ON DELETE SET NULL` ; commandes non supprimables par cascade (`customer` en `RESTRICT`) (2026-12-10).
- Choix produit (utilisateur, 2026-12-10) : pays de référence **Belgique** ; marque/fabricant (facultative), TVA, adresse de livraison et frais de port **à modéliser** ; compte client **non obligatoire** (commande en invité possible) (2026-12-10).
- ADR 0002 : entité `Brand` (`Product.brand` nullable `RESTRICT`, nom copié dans `OrderItem.productBrand`) ; prix **TTC**, taux de TVA par produit en points de base (enum `VatRate: int` aux taux **belges** 2100/1200/600/0, défaut 2100), TVA extraite **par ligne** en entier, arrondi au centime demi supérieur (`App\Pricing\Vat`), taux et TVA stockés sur `OrderItem`, totaux HT/TVA/TTC stockés sur `Order` (2026-12-10).
- ADR 0002 : adresse de livraison = embeddable `Address` (`shipping_*`) fourni au constructeur de `Order` ; livraison **BE uniquement** (`countryCode` défaut `BE`) ; port = forfait 990 TTC, gratuit dès 30000, TVA port 2100 (`app.shipping.*`, `ShippingCostCalculator` étape 9), snapshot via `Order::applyShipping()` ; `Order.customer` nullable `SET NULL` (remplace le `RESTRICT` de l'ADR 0001), email/prénom/nom toujours copiés sur la commande (2026-12-10).
- Images de démo : `imageFilename` = `demo/<slug-categorie>.png`, dossier `public/uploads/products/demo/` versionné (exception `.gitignore`), uploads réels ignorés ; `AppFixtures` délègue à `AppStory` (`doctrine:fixtures:load` ignore `#[AsFixture]`) (2026-12-10).
- Tests : base `app_test` (`dbname_suffix: _test`) ; droits de `app` donnés par `docker/mariadb/init/01-test-database.sql` sur un volume neuf, par `GRANT` root manuel sur un volume existant ; tests Foundry 2 = entités non proxifiées, `static::createClient()` avant toute factory (2026-12-10).
- Front : CSS maison via AssetMapper, sans framework CSS ni CDN ; prix formatés par le filtre Twig `|price` en arithmétique entière (2026-12-10).
- Authentification (étape 7, 2026-12-10) : CSRF **stateless** conservé (audit : vérification d'origine suffisante, pas de session pour les anonymes) ; logout POST + CSRF ; `/admin` exige `ROLE_ADMIN` **et** `IS_AUTHENTICATED_FULLY` ; email normalisé dans `User` (`normaliserEmail()`) et au chargement (`UserRepository::loadUserByIdentifier()`) ; mot de passe 12–4096 + `PasswordStrength` MEDIUM, sans `NotCompromisedPassword` (appel réseau) ; énumération d'email à l'inscription **acceptée**, atténuée par un limiteur (5 POST / 15 min / IP). Tests : vider `cache.rate_limiter` dans `setUp()`.
- `strict_types` : les fichiers générés (`config/reference.php`) sont exclus de la règle (2026-12-10).

## Points ouverts

- Calcul du port codé en constantes dans `OrderFactory` (fixtures) : à remplacer par `ShippingCostCalculator` à l'étape 9.
- Vich `delete_on_remove` : supprimer depuis l'admin un produit de démo effacerait son image partagée dans `demo/`.

- Accès d'un invité à sa commande (référence + email ou URL signée) : à concevoir à l'étape 9.
- TVA du port à taux unique 21 % : simplification (en droit belge, le port suit le régime du bien livré).
- Index `IDX_3B1CE6A39395C3F3` sur `customer_order.customer_id` redondant avec `idx_order_customer_created` (généré par Doctrine, laissé tel quel).
- `framework.default_locale` encore `en` : passer en `fr` / `fr_BE` (au plus tard avec la traduction).
- Catalogue : une page au-delà de la dernière répond 200 « Aucun produit à afficher » (pas de 404).
- Nom de branche `featurs/08-front` (coquille, numérotation) : à renommer éventuellement par l'humain.
- Oracle temporel à la connexion (compte existant ≈ 470 ms vs inexistant ≈ 90 ms) : hachage factice à ajouter si l'énumération à l'inscription est un jour supprimée (vérification d'email).
- Vérification d'email à l'inscription (ex. `symfonycasts/verify-email-bundle`) : non faite.
- Préproduction : configurer `trusted_proxies` / `trusted_headers`, sinon les limiteurs par IP bloquent tout le monde derrière un proxy.
- Fixtures : empêcher `doctrine:fixtures:load` hors dev/test (admin de démo au mot de passe public `demo1234`).
- Étape 11 : vérifier que le back-office EasyAdmin est couvert par la règle `/admin` (`allow_if`) et activer les 3 tests skippés de `AuthentificationTest` (le cas remember-me est écrit à l'aveugle, nom du cookie de session `MOCKSESSID` supposé).
- Messages d'authentification traduits en dur dans `login.html.twig` (correspondance `starts with`) : passer par le domaine `security` quand la locale sera `fr`.
