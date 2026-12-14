# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-14** — Branche `features/15-preprod`. Étapes 0 à 13 committées. Intégration du design faite (non committée, ADR 0005, fiche `documentation-dev/2026-12-14_10-41_Integration-du-design.md`) : CSS du design, héros, cartes, recherche et tri côté serveur, images `.webp` ; 597 tests verts ; rendu des pages panier/checkout/commande/paiement à contrôler visuellement par l'utilisateur ; `design/` non versionné (à décider : versionner ou ignorer). CI GitHub Actions (jobs `tests` et `prod`) jamais encore exécutée sur GitHub ; préproduction préparée et testée en local (`compose.prod.yaml`, `Dockerfile.prod`, Caddy, `bin/deploy-preprod.sh`, guide `docs/devops/vps-preprod.md`). **Aucun VPS encore** : déploiement à faire par l'utilisateur en suivant le guide. Identifiants de démo (dev) : `admin@example.com` / `client@example.com`, mot de passe `demo1234`. phpMyAdmin : connexion manuelle `app`/`app` (ou `root`/`root`). Poste macOS : CLI Docker dans `~/.docker/bin` (absente du `PATH` des sessions Claude Code : préfixer les commandes) ; utiliser `docker compose exec -T php ... </dev/null` (sans `-T`, certaines commandes bloquent). Toutes les étapes du PLAN sont faites ; reste « Plus tard » (traduction) et les points ouverts.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [x] Concevoir et implémenter le modèle de données (étape 4)
- [x] Données de démo Foundry (étape 5)
- [x] Catalogue public (étape 6)
- [x] Authentification (étape 7)
- [x] Panier (étape 8) et commande + workflow `order_process` (étape 9)
- [x] Paiement factice (étape 10)
- [x] Back-office EasyAdmin (étape 11)
- [x] Qualité, sécurité et documentation (étape 12)
- [x] CI GitHub Actions et préparation de la préproduction (étape 13)
- [x] Intégrer le design fourni par l'utilisateur dans `design/` aux gabarits Twig et au CSS AssetMapper (ADR 0005, 2026-12-14)
- [ ] Revue visuelle du design par l'utilisateur (mobile, panier, checkout, commande, paiement) et ajustements éventuels
- [ ] Premier déploiement sur un VPS de préproduction (guide `docs/devops/vps-preprod.md`) — quand l'utilisateur aura un VPS
- [ ] Commandes `refunded` dans `AppStory` (débloqué : pas de remise en stock au remboursement)
- [x] Écrire les tests du modèle (Vat, Order, OrderItem, Address, intégration Doctrine) — agent `testeur` (cas listés dans l'ADR 0002)
- [x] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` (étape 12)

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
- ADR 0003 (étapes 8-9) : `CartService` en session (clés UUID RFC 4122, quantité 1..min(10, stock), 30 lignes max, plafonnement silencieux, `CartException` si indisponible, purge/normalisation dans `getSummary()`, aucune session démarrée en simple lecture) ; DTO `CartLine`/`CartSummary` ; composants Live `AddToCartButtonComponent`, `CartLiveComponent`, `CartBadgeComponent` (header) reliés par `emit('cart:updated')` + `#[LiveListener]`, pas de CSRF Live (UX 3 : en-têtes obligatoires) ; `ShippingCostCalculator::quote()/applyTo()` + `ShippingQuote` (2026-12-11).
- ADR 0003 : workflow `order_process` en `state_machine`, places `App\Enum\OrderStatus::*`, `!php/enum` ; `submit` (cart→pending_payment, garde `is_valid(subject, ['Default','checkout'])`), `pay`, `ship`, `cancel` (cart|pending_payment), `refund` (paid|shipped) ; entité `Order` inchangée (`MethodMarkingStore` 7.4 gère les `BackedEnum`) ; aucune migration (2026-12-11).
- ADR 0003 : checkout `/commander` par formulaire Data Mapper sur `CheckoutData` readonly (contact en groupe `guest`, code postal belge, pays forcé `BE`), limiteur 10/15 min/IP ; `OrderPlacer` vérifie le stock hors transaction **sans verrou ni décrémentation** (verrou pessimiste reporté au `pay`, étape 10), puis `wrapInTransaction` (snapshot, port, `submit`) et vide le panier après commit ; référence `OrderReferenceGenerator` (alphabet 32 symboles, `Randomizer`, horloge `Europe/Brussels`) (2026-12-11).
- Étape 10 (2026-12-11) : emails routés en `sync` en dev/test (**choix utilisateur**, pas de service worker) ; `PaymentGatewayInterface::startPayment(Order): string` + `FakePaymentGateway` (`#[AsAlias]`) ; `PaymentProcessor` : succès = transaction, verrous `PESSIMISTIC_WRITE` commande puis produits triés par id, contrôle statut + stock, `apply('pay')` ; échec = aucune transition, retour à la page commande ; abandon = `cancel` ; abonné `completed.pay` : décrément du stock + `TemplatedEmail` ; après checkout, redirection vers `/paiement/{id}`. Correctifs d'audit : `trusted_hosts` (`TRUSTED_HOSTS`), `ORDER_PAY` (propriétaire ou session invité, `pending_payment`, pas l'admin), limiteur checkout par email (3/h), noms restreints (lettres, espaces, `'’-.`), accès invité vidé à la connexion, lien de suivi 7 jours.
- ADR 0003 : accès à une commande `/commande/{id}` par `OrderVoter` (`ORDER_VIEW` : admin, propriétaire, ou id en session via `GuestOrderAccess`), refus en 404 ; suivi invité par URL signée `/commande/{id}/suivi` (`#[IsSignatureValid]`, 30 jours) ; fixtures : port via `ShippingCostCalculator`, commandes soumises/annulées dès l'étape 9, `paid`/`shipped`/`refunded` à l'étape 10 (2026-12-11).
- ADR 0004 (étape 11) : EasyAdmin 5 sous `/admin` (`#[AdminDashboard(routePath: '/admin', routeName: 'admin')]`), `#[IsGranted('ROLE_ADMIN')]` + `IS_AUTHENTICATED_FULLY` sur chaque contrôleur admin en plus de l'`access_control` ; `batchDelete` désactivé partout ; `Order` en consultation seule, transitions admin `ship`/`cancel`/`refund` (jamais `pay` ni `submit`) en POST + CSRF depuis la page détail, via `AdminOrderTransitioner` (verrou `PESSIMISTIC_WRITE`, `can()`) ; pas de CRUD `OrderItem` (2026-12-11).
- ADR 0004 : stock éditable à la création seulement, puis « Ajuster le stock » relatif (`StockAdjuster`, `PESSIMISTIC_WRITE`), sans `#[Version]` ni migration (audit I4) ; prix `MoneyField` EUR `setStoredAsCents()` + `input: integer` ; Vich `delete_on_update`/`delete_on_remove: false` et `allow_delete: false` (snapshots `OrderItem.productImage` et images `demo/` préservés, orphelins acceptés) (2026-12-11).
- ADR 0004 : suppression refusée (flash) d'un produit référencé par un `OrderItem` (désactiver à la place), d'une catégorie/marque utilisée, de son propre compte ; `User` sans création ni mot de passe dans l'admin, email en lecture seule, rôle admin non modifiable sur soi-même ; remboursement **sans remise en stock automatique** (**choix utilisateur**) (2026-12-11).
- ADR 0004, choix utilisateur (2026-12-11) : pas de paiement manuel par l'admin (`pay` hors liste blanche) ; email d'expédition par `OrderShippedSubscriber` sur `workflow.order_process.completed.ship` (`TemplatedEmail`, lien de suivi signé pour un invité, transport `sync` en dev/test) ; `framework.default_locale: fr` dès l'étape 11, messages de connexion via `error.messageKey|trans(error.messageData, 'security')` (plus de correspondances en dur dans `login.html.twig`).
- Étape 11, correctifs d'audit (2026-12-11) : dernier admin protégé sous verrou (`AdminUserGuard`, `JSON_CONTAINS … FOR UPDATE`, contrôle et écriture dans la même transaction) ; formulaires EasyAdmin en CSRF de session `admin-entity` (`DashboardController::configureCrud()`), stock `admin-stock` ; images ≤ 4000×4000 ; `Product::MAX_PRICE_IN_CENTS` 10 000 000 et `MAX_STOCK` 100 000 ; email d'expédition envoyé **après** le commit (`OrderShippedSubscriber::sendPending()` appelé par `AdminOrderTransitioner`), échec SMTP journalisé + flash, l'expédition reste faite ; les fixtures `expediee()` n'envoient pas d'email.
- Étape 12 (2026-12-11) : outillage **PHPStan niveau 8 sans baseline** (extensions Symfony, Doctrine via `tests/object-manager.php`, PHPUnit ; ignores ciblés et commentés) et **PHP-CS-Fixer** (`@Symfony`, `@Symfony:risky`, `migrations/` exclues, cache `var/`) — **choix utilisateur** ; lancés par `verificateur`.
- Étape 12, correctifs d'audit (2026-12-11, **choix utilisateur** « tout le côté dev ») : ports phpMyAdmin/Mailpit/MariaDB en `127.0.0.1`, **8000 ouvert au LAN** (tests mobiles), phpMyAdmin sans auto-login ; en-têtes nginx `X-Frame-Options: DENY`, `CSP frame-ancestors 'none'`, `nosniff`, `Referrer-Policy` (au niveau `server`, aucun `add_header` dans les `location`) ; `server_tokens off`, `expose_php = Off` ; règles de saisie `App\Dto\InputRules` (noms et adresses, anti-hameçonnage des emails) ; `OrderVoter` : branche admin exige `IS_AUTHENTICATED_FULLY` ; Liip `data_root` = `public/uploads/products` (chemins `imagine_filter` sans préfixe) ; Vich `UniqidNamer` + `detectCorrupted` ; `App\Security\LoginRateLimiter` (IP 25/min, identifiant+IP 5/min, identifiant 20/h).
- Étape 13 (2026-12-11, **choix utilisateur**) : CI sur chaque push et chaque PR vers `main` (job `tests` + job `prod`) ; préproduction **Docker Compose** sur VPS, déploiement **manuel** par `bin/deploy-preprod.sh` (pas de déploiement automatique), aucun VPS pour l'instant ; `compose.prod.yaml` autonome (Caddy HTTPS + HSTS 300 s au départ, nginx 1.28, php-fpm, worker `messenger:consume async`, MariaDB sans port, réseau `db` `internal: true`, service `init` chown, `fixtures` en profil `tools`) ; secrets dans `.env.prod.local` non versionné (modèle `.env.prod.local.dist`).
- Étape 13, sécurité prod (2026-12-11) : `when@prod` `trusted_proxies` (`private_ranges`) + `x-forwarded-for/proto/host` (**pas** `-port`), `cookie_secure` et `remember_me.secure` à `true`, Monolog `nested` en `info` ; `APP_FAKE_PAYMENT_ENABLED` **désactivée par défaut en prod** (activation explicite obligatoire, `true` en préproduction sandbox) ; `DEMO_ADMIN_PASSWORD` (≥ 12 caractères) requis par le service `fixtures`, `demo1234` reste en dev/test ; **pas d'enregistrement DNS AAAA** (docker-proxy masquerait les IP IPv6) ; MariaDB root limité à `localhost`, mots de passe via `MYSQL_PWD` ; journaux d'accès sans query string (URL signées).
- ADR 0005 (2026-12-14, proposé) : design « Aperture Winds » repris comme référence dans `assets/styles/app.css` (pas de copie de `design/symfony/`, pas de préfixe `aw-`, classes testées conservées) ; **zéro JS maison** (`storefront.js` abandonné, pas de `<dialog>`, panier = composants Live) ; recherche `q` et tri `tri` (`App\Enum\CatalogueSort`) **côté serveur** dans `CatalogueQuery`/`paginateActive()` (paramètres optionnels, jokers `LIKE` échappés) ; catégories retirées de l'en-tête (puces sur accueil/catalogue), loupe = lien vers `/catalogue#recherche` ; hero et favicon dans `assets/images/`, photos `.webp` dans `public/uploads/products/demo/` (gd WebP vérifié), `.png` conservés, filtre Liip `product_card` 708×506 ; polices OFL auto-hébergées dans `assets/fonts/` seulement une fois fournies (sinon pile système) ; nom « Souffle & Anche » conservé ; emails hors périmètre ; aucune migration.
- Design, choix utilisateur (2026-12-14) : nom « Souffle & Anche », **polices système** (pas de fichiers de polices pour l'instant) ; images de l'export Figma (`.webp`, favicon) déclarées **libres de droits** par l'utilisateur ; chaque catégorie affiche une photo du design (la plus proche pour les 8 sans photo propre, `AppStory::PHOTOS_CATEGORIE`), `.png` conservés sur disque.

## Points ouverts

- Commandes `pending_payment` sans expiration (audit I2) : `cancel` planifié (ex. 48 h) à envisager.
- Paiement d'un produit désactivé après le checkout accepté (audit I3) : choix métier à confirmer.
- `PaymentException` levée dans `wrapInTransaction` ferme l'EntityManager : ne pas toucher Doctrine après le `catch` (audit I1).
- Un invité qui se connecte perd l'accès de session à sa commande invitée (effet du correctif B2) ; il garde le lien signé de l'email une fois payée.
- Checkout : le limiteur (10/15 min/IP) n'est consommé qu'après un formulaire valide.
- TVA du port à taux unique 21 % : simplification (en droit belge, le port suit le régime du bien livré).
- Index `IDX_3B1CE6A39395C3F3` sur `customer_order.customer_id` redondant avec `idx_order_customer_created` (généré par Doctrine, laissé tel quel).
- Catalogue : une page au-delà de la dernière répond 200 « Aucun produit à afficher » (pas de 404).
- Nom de branche `featurs/08-front` (coquille, numérotation) : à renommer éventuellement par l'humain.
- Oracle temporel à la connexion (compte existant ≈ 470 ms vs inexistant ≈ 90 ms) : hachage factice à ajouter si l'énumération à l'inscription est un jour supprimée (vérification d'email).
- Vérification d'email à l'inscription (ex. `symfonycasts/verify-email-bundle`) : non faite.
- Fichiers images orphelins dans `public/uploads/products/` (Vich ne supprime plus rien) : commande de nettoyage à prévoir (épargner `demo/` et les fichiers référencés par `Product` ou `OrderItem`) (audit I2 étape 11).
- Back-office : aucun journal d'audit des actions admin (expédition, remboursement, rôles, suppressions) (audit I4 étape 11).
- `refund` ne passe pas par `PaymentGatewayInterface` : à brancher avant la transition lors du passage à Stripe (audit I3 étape 11).
- Lien de suivi signé de 7 jours, peut-être court pour un email d'expédition (choix produit).
- Pages `/admin/_ea_ui_kit` d'EasyAdmin : protégées, à désactiver en production (`easyadmin.ui_kit.enabled`).
- Verrou « dernier admin » non prouvé par un test réellement concurrent ; une course à la suppression répond 403 au lieu d'un flash.
- Remplacement d'image dans la même seconde que la création non détecté (`updatedAt` à la seconde) : sans effet en usage réel.
- CSP complète (au-delà de `frame-ancestors`) compatible AssetMapper / importmap / Symfony UX / EasyAdmin : à étudier.
- Test sur mobile : `trusted_hosts` refuse l'accès par l'IP du Mac (400) ; ajouter l'IP à `TRUSTED_HOSTS` dans `.env.local` si besoin.
- Barre de debug / profiler avec `X-Frame-Options: DENY` : non vérifiés dans un navigateur.
- Comptes créés avant la règle de saisie des noms (`InputRules`) : noms éventuellement non conformes recopiés dans les commandes et emails.
- Adresse « Av.Louise » (point collé) refusée par la règle anti-domaine : effet de bord accepté.
- Limiteur de connexion par compte (20/h) : un tiers connaissant l'email peut bloquer la connexion de la victime 1 h (captcha / alerte à envisager).
- Emails des invités non vérifiés : vérification d'email avant envoi de contenu à envisager (audit M2 étape 12).
- Lien de suivi signé non révocable (7 jours, même commande annulée) : inclure statut/`updatedAt` dans la signature à envisager (audit B6).
- Couverture de tests non mesurée (ni Xdebug ni PCOV dans l'image PHP).
- Stripe (à venir) : signature du webhook, idempotence par id d'événement, contrôle montant/devise avant `apply('pay')`.
- Email de paiement : envoyé dans la transaction (`sync` en dev/test, `async` en prod) ; une outbox atomique reste à envisager (l'email d'expédition part déjà après commit).
- CI : actions GitHub épinglées par tag (`@v4`, `@v2`) et non par SHA ; Dependabot non configuré (audit B5 étape 13, choix utilisateur : plus tard).
- CI jamais exécutée sur GitHub : vérifier au premier push (PHP 8.5 dans `setup-php`, `importmap:install` réseau, `cache:warmup` sur runner vierge).
- Préproduction non testée en réel : certificat Let's Encrypt / chaîne Caddy HTTPS, envoi SMTP réel depuis le réseau `internal`, image x86 (build arm64 seulement), commandes du guide (Docker, `ufw`, SSH, SQL de promotion admin).
- `app.mailer.from` : domaine fictif, à remplacer par un domaine réel avant tout SMTP réel.
- HSTS démarre à 300 s : l'allonger après validation (procédure dans le guide).
- `composer.json` exige `php >=8.2` alors que le projet cible PHP 8.5 (avertissement de PHP-CS-Fixer) : aligner la contrainte.
- `shellcheck` absent du poste : `bin/deploy-preprod.sh` contrôlé seulement par `bash -n`.
- Dépréciations Doctrine (`QueryBuilder::orderBy`) journalisées en prod : à corriger.
- Image PHP de prod volumineuse (≈ 935 Mo, chaîne de compilation conservée) : build multi-étapes plus fin possible.
- Photos propres manquantes pour 8 catégories (hautbois, bassons, trombones, cors, harmonicas/flûtes à bec, anches, becs/embouchures, étuis) : elles reprennent la photo du design la plus proche (`AppStory::PHOTOS_CATEGORIE`) en attendant de vraies photos.
- Tris `nom` et `nouveautes` non testés en fonctionnel (ordre dépendant de `createdAt`).
