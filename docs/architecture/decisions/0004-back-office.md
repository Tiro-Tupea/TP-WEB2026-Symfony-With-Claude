# 0004 — Back-office EasyAdmin 5

- **Date** : 2026-12-11
- **Statut** : accepté (choix produit confirmés par l'utilisateur le 2026-12-11, voir § 9 à 11)
- **Périmètre** : étape 11 du `PLAN.md` : tableau de bord et CRUD `Product`, `Category`, `Brand`, `User`, `Order` (consultation et transitions de workflow) ; accès réservé à `ROLE_ADMIN`.
- **S'appuie sur** : [ADR 0001](0001-modele-de-donnees.md) (statut écrit par le workflow, snapshot `OrderItem`), [ADR 0002](0002-marque-tva-livraison-invite.md) (prix TTC, `VatRate`, `Brand`, `customer` en `SET NULL`), [ADR 0003](0003-panier-checkout-workflow.md) (workflow `order_process`, verrous du paiement).

## Contexte

Le site public, le panier, le checkout et le paiement factice existent (étapes 6 à 10). `easycorp/easyadmin-bundle` **5.10.4** est installé, `config/routes/easyadmin.yaml` charge `easyadmin.routes`, mais aucun contrôleur d'administration n'existe : `/admin` répond 404 et 3 tests de `AuthentificationTest` sont ignorés.

Vérifications faites dans `vendor/` :
- Le tableau de bord se déclare par `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]`. Toutes les routes CRUD sont générées **sous le `routePath` du tableau de bord** (`/admin/{crud}`, `/admin/{crud}/{entityId}/edit`, `/admin/{crud}/{entityId}/delete` en POST…). Une méthode de contrôleur CRUD peut déclarer sa propre route par `#[AdminRoute(path: ..., name: ..., options: ['methods' => [...], 'requirements' => [...]])]`, préfixée par le chemin du tableau de bord et du CRUD. La règle `access_control` `^/admin` couvre donc toutes les routes d'administration.
- `Action::renderAsForm()` produit un `<form method="POST">` **sans jeton CSRF**. La page « détail » inclut chaque action par `include(item.templatePath, ...)` : un gabarit d'action personnalisé (`setTemplatePath()`) peut donc porter un champ `_token`. La suppression native d'EasyAdmin vérifie un jeton de session `ea-delete-<FQCN>`.
- `MoneyField::setStoredAsCents()` règle `divisor: 100`, mais `MoneyType` a `input: 'float'` par défaut : sans `input: 'integer'`, le formulaire renverrait un `float` à `setPriceInCents(int)`.
- Vich : `delete_on_update` (listener `preUpdate`) et `delete_on_remove` (`preRemove`/`postFlush`) suppriment physiquement le fichier ; l'option `allow_delete` de `VichImageType` appelle `UploadHandler::remove()`, qui supprime aussi le fichier. Or `OrderItem.productImage` (snapshot) **référence le même fichier**, affiché par `templates/order/show.html.twig`, et les images de démo `demo/<slug-categorie>.png` sont **partagées** par plusieurs produits.
- `PaymentProcessor::pay()` verrouille (`PESSIMISTIC_WRITE`) la commande puis les produits, et l'abonné `completed.pay` appelle `Product::decreaseStock()`. Doctrine n'écrit que les colonnes modifiées : un formulaire d'édition qui ne contient pas `stock` n'écrase pas le stock.

## Décision

### 1. Accès et sécurité

- `App\Controller\Admin\DashboardController` (`#[AdminDashboard(routePath: '/admin', routeName: 'admin')]`) et **chaque** contrôleur CRUD portent `#[IsGranted('ROLE_ADMIN')]` **et** `#[IsGranted('IS_AUTHENTICATED_FULLY')]` (défense en profondeur, en plus de l'`access_control` `^/admin` existant, inchangé).
- Test d'architecture : toute classe de `App\Controller\Admin` porte ces attributs, et toute route dont le contrôleur est dans `App\Controller\Admin` a un chemin commençant par `/admin`.
- Actions destructrices ou d'état en **POST + CSRF** uniquement : suppression native (jeton EasyAdmin), transitions de commande (jeton de session `admin-order-transition`, gabarit d'action dédié), ajustement de stock et formulaires CRUD (jetons de session `admin-stock` et `admin-entity`, voir « Correctifs d'audit », B2).
- Suppression par lot (`batchDelete`) désactivée sur tous les CRUD.
- Lien « Back-office » dans l'en-tête du site, affiché si `is_granted('ROLE_ADMIN')`.

### 2. Commandes (`Order`) : consultation et transitions uniquement

- Actions `new`, `edit`, `delete`, `batchDelete` **désactivées**. Aucun champ de formulaire, aucune action « changer le statut ».
- `OrderItem` n'a **pas** de contrôleur CRUD : les lignes s'affichent en lecture seule dans la page détail de la commande (gabarit de champ).
- Transitions accessibles à l'admin : **`ship`, `cancel`, `refund`** (liste blanche). `submit` et `pay` sont **exclues** : `pay` reste réservée au `PaymentProcessor` (verrous, contrôle du stock, décrément, email).
- Une action par transition, sur la page **détail** seulement, affichée si `$workflow->can($order, $transition)`, rendue par un gabarit de formulaire POST avec jeton CSRF et confirmation.
- Une seule route : `#[AdminRoute(path: '/{entityId}/transition/{transition}', name: 'transition', options: ['methods' => ['POST'], 'requirements' => ['transition' => 'ship|cancel|refund']])]`.
- Le contrôleur délègue à `App\Service\Admin\AdminOrderTransitioner::apply(Uuid $orderId, string $transition): Order`, qui, dans `wrapInTransaction` : relit la commande en `PESSIMISTIC_WRITE` (sérialisation avec `PaymentProcessor`, qui verrouille d'abord la commande), vérifie la liste blanche puis `can()` (sinon `AdminOrderTransitionException` avec un message lisible), et applique la transition. Comme pour l'audit I1, l'exception ferme l'EntityManager : le contrôleur ne touche plus Doctrine après le `catch` (flash + redirection).
- `cancel` ne remet rien en stock : le stock n'est décrémenté qu'au `pay`.
- **Remboursement** : **aucune remise en stock automatique** (choix utilisateur confirmé ; l'admin réajuste manuellement si la marchandise revient, voir § 3). Aucun appel à la passerelle : `PaymentGatewayInterface` n'est **pas** étendue (passerelle factice ; une vraie passerelle devra rembourser via un abonné `workflow.order_process.transition.refund` ou une méthode `refund()` ajoutée à ce moment-là).

### 3. Produits : stock sans *lost update* (audit I4)

**Ajustement relatif sous verrou pessimiste**, pas de `#[Version]` :
- Le champ `stock` est éditable **à la création seulement** (aucune concurrence possible). À l'édition, il est affiché en lecture seule et **absent du formulaire** : Doctrine n'écrit donc jamais la colonne `stock` depuis le formulaire d'édition.
- Action « Ajuster le stock » (page dédiée, `#[AdminRoute(path: '/{entityId}/stock', name: 'stock', options: ['methods' => ['GET', 'POST']])]`) : formulaire sur DTO `readonly` `StockAdjustmentData` (`delta` entier non nul, borné), délégué à `App\Service\Admin\StockAdjuster::adjust(Uuid $productId, int $delta): Product`, qui, dans `wrapInTransaction`, relit le produit en `PESSIMISTIC_WRITE` et appelle `increaseStock()` ou `decreaseStock()` (exception si le stock deviendrait négatif). Même verrou que le paiement : les deux opérations se sérialisent.
- Prix : `MoneyField` `EUR`, `setStoredAsCents()`, `setNumDecimals(2)`, **`setFormTypeOption('input', 'integer')`** (jamais de `float` vers l'entité). TVA : choix sur l'enum `VatRate` (libellés `label()`).

### 4. Images : ne jamais supprimer de fichier

- `config/packages/vich_uploader.yaml` : `delete_on_update: false` et `delete_on_remove: false`.
- `VichImageType` : `allow_delete: false` (on remplace une image, on ne la supprime pas depuis l'admin).
- Raisons : préserver l'image des snapshots `OrderItem.productImage` et les images de démo partagées sous `demo/`. Conséquence assumée : des fichiers orphelins s'accumulent dans `public/uploads/products/` (bac à sable ; une commande de nettoyage qui épargne `demo/` et les fichiers référencés par `product` ou `order_item` pourra être ajoutée plus tard).

### 5. Suppressions (catalogue et comptes)

- `Product` : suppression **refusée** (message flash, redirection) si au moins un `OrderItem` le référence ; l'admin le désactive (`isActive`) à la place. Sinon suppression permise (le fichier image reste).
- `Category`, `Brand` : suppression refusée si des produits les référencent (`RESTRICT` en base) : message flash au lieu d'une erreur SQL.
- `User` : suppression permise sauf **son propre compte** ; les commandes passent `customer = NULL` (`SET NULL`), leurs coordonnées copiées restent.
- La règle est centralisée dans `App\Service\Admin\DeletionPolicy::refusalReason(object $entity, ?User $actor): ?string`, appelée par une surcharge de `delete(AdminContext)` dans chaque contrôleur CRUD concerné, **avant** `parent::delete()`.

### 6. Utilisateurs

- Pas de création depuis l'admin (`new` désactivée : les comptes naissent par l'inscription), aucun champ mot de passe, aucun hash affiché.
- Éditables : prénom, nom, rôle administrateur (choix unique `ROLE_ADMIN`, `ROLE_USER` restant implicite). Email et date de création en lecture seule (l'email est l'identifiant de connexion et la clé d'accès invité).
- Un admin ne peut **ni retirer son propre `ROLE_ADMIN` ni supprimer son compte** : champ rôle désactivé sur son propre compte (un champ désactivé n'est pas soumis) et garde serveur `App\Service\Admin\AdminUserGuard` dans `updateEntity()` et `delete()` (le dernier administrateur est protégé sous verrou, voir « Correctifs d'audit », B1).
- Un utilisateur rétrogradé est déconnecté à sa requête suivante (rôles comparés au rafraîchissement du jeton).

### 7. Tableau de bord

Compteurs et listes via `App\Service\Admin\DashboardStats` (contrôleur maigre) : commandes `paid` à expédier, commandes `pending_payment`, produits actifs en stock bas (seuil `app.admin.low_stock_threshold`, 3), 5 dernières commandes. Menu : Tableau de bord ; Catalogue (Produits, Catégories, Marques) ; Ventes (Commandes) ; Clients (Utilisateurs) ; « Retour au site ».

### 8. Schéma

**Aucune migration** : pas de `#[Version]`, aucune colonne ajoutée.

### Correctifs d'audit (étape 11)

- **B1** : dernier administrateur protégé sous verrou. `AdminUserGuard::assertAdminRemains()` lit les administrateurs par `SELECT id FROM user WHERE JSON_CONTAINS(roles, '"ROLE_ADMIN"') FOR UPDATE`. Il est appelé dans la **même transaction** que la mise à jour ou la suppression du compte (`UserCrudController`), ce qui sérialise deux rétrogradations concurrentes. Cela remplace le comptage `LIKE` sans verrou prévu au départ.
- **B2** : jetons CSRF **de session** (hors `stateless_token_ids`) pour l'admin : `admin-entity` pour les formulaires CRUD (`DashboardController::FORM_CSRF_TOKEN_ID`, via `Crud::setFormOptions()`), `admin-stock` pour l'ajustement de stock, en plus de `admin-order-transition`.
- **B3** : images produit limitées à **4000 × 4000 px** (`Assert\Image` `maxWidth`/`maxHeight`), en plus de 2 Mo et JPEG/PNG/WebP.
- **B4** : bornes métier sur `Product` : `MAX_PRICE_IN_CENTS = 10_000_000` (100 000,00 €) et `MAX_STOCK = 100_000`, vérifiées par la validation et par `increaseStock()` / `StockAdjuster`.
- **B5** : email d'expédition après le commit (voir § 10).

## Alternatives écartées

- **`#[Version]` sur `Product`** : migration, et protection illusoire sans effort supplémentaire, car EasyAdmin recharge l'entité au POST (la version lue est déjà la plus récente) ; il faudrait transporter la version dans un champ caché et appeler `lock(..., OPTIMISTIC, $version)`, puis gérer `OptimisticLockException` dans l'UI. L'ajustement relatif sous verrou réutilise le mécanisme du paiement et exprime mieux le métier (entrée/sortie de marchandise).
- **Stock absolu éditable avec verrou** : la valeur saisie a été calculée sur une lecture antérieure : le verrou ne corrige pas l'écart.
- **Écouteur Vich `PRE_REMOVE` qui annule la suppression des fichiers référencés ou sous `demo/`** : plus fin, mais requête par suppression et cas limites (remplacement d'image d'un produit déjà commandé) ; à reconsidérer avec une commande de nettoyage.
- **Actions de transition sur la liste (index)** : les actions de ligne sont rendues dans un menu déroulant qui n'utilise pas forcément le gabarit d'action ; `renderAsForm()` n'a pas de CSRF. Limitées à la page détail.
- **Transition `pay` par l'admin** : contournerait les verrous et contrôles du `PaymentProcessor` ; un paiement manuel (virement) serait une nouvelle fonctionnalité, à concevoir si besoin.
- **CRUD `OrderItem`** : contraire au snapshot immuable.
- **Champ mot de passe dans l'admin** : pas de mot de passe en clair manipulé par un tiers ; une réinitialisation par email serait la bonne voie (hors périmètre).

## Conséquences

- 3 tests ignorés de `AuthentificationTest` deviennent exécutables (le garde-fou `ignorerSiRouteAdminAbsente()` peut être supprimé).
- Les fichiers d'images ne sont plus jamais effacés par l'application.
- Le point ouvert « remise en stock au remboursement » est tranché (pas de remise automatique) : les commandes `refunded` peuvent être ajoutées à `AppStory`.
- Passage de la locale par défaut en `fr` (§ 11) : l'interface EasyAdmin, les messages de validation et ceux de sécurité passent en français ; les tests qui vérifient des messages en anglais sont à adapter.

## Choix produit confirmés par l'utilisateur (2026-12-11)

### 9. Remboursement et paiement manuel

- Remboursement : **pas de remise en stock automatique** (confirmé).
- Paiement manuel par l'admin : **non** ; `pay` reste hors de la liste blanche `AdminOrderTransitioner::TRANSITIONS` (confirmé).

### 10. Email d'expédition

- Nouvel abonné `App\EventSubscriber\OrderShippedSubscriber`, `#[AsEventListener(event: 'workflow.order_process.completed.ship')]`, sur le modèle de `OrderPaidSubscriber` : `TemplatedEmail` (expéditeur `%app.mailer.from%`, « Souffle & Anche »), sujet « Votre commande {référence} a été expédiée », gabarits `emails/order_shipped.html.twig` et `.txt.twig` (référence, lignes du snapshot, adresse de livraison).
- Lien de suivi signé (`OrderTrackingUrlGenerator`) pour une commande invitée (`isGuest()`), comme l'email de paiement ; lien vers `/compte` ou la page commande sinon.
- Transport `sync` en dev/test (décision étape 10), email visible dans Mailpit. L'abonné ne touche ni au stock ni au statut.
- Envoi **après le commit** (correctif d'audit B5) : l'abonné (`ResetInterface`) se contente de mémoriser la commande sur `completed.ship`. `AdminOrderTransitioner::apply()` appelle `discardPending()`, exécute la transaction (et rappelle `discardPending()` si elle échoue), puis `sendPending()` après le commit. Un échec SMTP (`TransportExceptionInterface`) est journalisé et signalé par un flash `warning`, **sans annuler l'expédition**. Aucun email ne part si la transaction échoue, ni depuis les fixtures (`OrderFactory::expediee()` n'appelle pas `sendPending()`). En préproduction, le transport `async` + outbox reste la cible.
- Tests : `ship` envoie exactement un email au `customerEmail` (`assertEmailCount(1)`, sujet, référence) ; lien signé présent pour un invité, absent pour un client connecté ; `cancel` et `refund` n'envoient pas d'email d'expédition.

### 11. Locale française

- `config/packages/translation.yaml` : `framework.default_locale: fr` (et `enabled_locales: ['fr', 'en']`, l'anglais étant la langue de traduction prévue).
- Messages d'authentification : supprimer les correspondances codées en dur (`messageKey == 'Invalid credentials.'`, `starts with 'Too many failed login attempts'`) de `templates/security/login.html.twig` et afficher `{{ error.messageKey|trans(error.messageData, 'security') }}`. La traduction vient de `symfony/security-core` (`security.fr.xlf`) ; une surcharge dans `translations/security.fr.yaml` est possible si un libellé doit différer (ex. message générique d'identifiants invalides).
- Tests : connexion échouée et limitation affichent le message français du domaine `security` ; vérifier les tests existants qui comparent des messages (validation, sécurité) après le changement de locale.
