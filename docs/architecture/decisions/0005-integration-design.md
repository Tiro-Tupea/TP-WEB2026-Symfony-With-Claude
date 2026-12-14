# 0005 — Intégration du design « Aperture Winds » au front public

- **Date** : 2026-12-14
- **Statut** : proposé (points ouverts au § 9, à confirmer par l'utilisateur)
- **Périmètre** : gabarits Twig publics (`templates/` hors `admin/` et `emails/`), `assets/styles/app.css`, images et polices, recherche et tri du catalogue. Le back-office EasyAdmin n'est pas concerné.
- **S'appuie sur** : [ADR 0003](0003-panier-checkout-workflow.md) (panier en composants Live, checkout), [ADR 0004](0004-back-office.md) (images Vich, snapshots `OrderItem.productImage`, images `demo/` conservées).

## Contexte

L'utilisateur a fourni dans `design/` (racine du dépôt, non versionné) un export Figma Make :
- `design/symfony/` : un gabarit Twig autonome (`templates/storefront/`), une feuille `public/storefront/storefront.css` limitée à `.aw` (préfixe `aw-`), un script `public/storefront/storefront.js` en JavaScript nu (panier en mémoire, recherche, filtre par famille `woodwind`/`bass` et tri **côté client** sur la page affichée, fiche rapide en `<dialog>`), et un jeu de données JSON factice (prix en cents USD) ;
- `design/public/instruments/*.webp` : `hero.webp` 1536×864 (179 Ko), six photos d'instruments 708×506 (rapport 1,4) ; `design/public/favicon.png` 96×96 ;
- `design/src/App.tsx` + `index.css` : maquette React/Tailwind, référence visuelle seulement.

Intentions visuelles : fond papier `#f8f6ef`, encre `#22241f`, gris `#56574d`, filets `#dcd7ca`, bronze `#75552c` ; héros sombre `#22241f` avec accents `#d8bd88`/`#e3cda1`/`#f1e6d0` ; titres en **Cormorant Garamond** (500/600/700, italique 500), texte en **DM Sans** (400–600), polices chargées par `@import` Google Fonts ; angles droits, filets d'un pixel, cibles de 44 px minimum, grille 1/2/3 colonnes (640/1024 px), conteneur de 1 600 px (marges 20/40/64 px), `prefers-reduced-motion`.

Contraintes du projet :
- CSS maison par AssetMapper, **ni framework CSS ni CDN** ; Symfony UX (Turbo Drive actif, Live Components) ; panier **uniquement** par `CartLiveComponent`, `AddToCartButtonComponent`, `CartBadgeComponent` (aucun `fetch()` maison) ;
- tout en français, prix par le filtre `|price` (centimes, `1 234,56 €`) ;
- `asset_mapper.missing_import_mode: strict` en dev/test : une `url()` de CSS vers un fichier absent fait échouer la compilation de l'asset ;
- Liip Imagine, driver `gd`, `data_root` = `public/uploads/products`. **Vérifié le 2026-12-14** dans l'image `php` : `gd_info()['WebP Support'] === true`, lecture (`imagecreatefromwebp`) et écriture (`imagewebp`) d'un `.webp` du design fonctionnelles ;
- le catalogue (`/catalogue`) est paginé côté serveur (`CatalogueQuery` : `page`, `categorie`), trié par nom, sans recherche ni tri ;
- les tests fonctionnels s'appuient sur des classes et des textes (voir § 7).

## Décision

### 1. Le design est une référence, pas un module à copier

- On **ne copie pas** `design/symfony/` tel quel (ni `public/storefront/`, ni le préfixe `aw-`, ni `storefront.js`). Les jetons de couleur, la typographie, les espacements et la composition sont reportés dans **`assets/styles/app.css`** (fichier unique, sections commentées, variables CSS `--c-*` réécrites avec la palette du design), chargé comme aujourd'hui par `assets/app.js`.
- Les **classes existantes servant de points d'accroche aux tests sont conservées** (§ 7) et restylées ; les nouveaux blocs reçoivent des classes sans préfixe, dans le même style de nommage.
- Les icônes SVG du design (`mark`, `search`, `bag`, `arrow`, `close`, `up-right`) passent dans une macro Twig `templates/_partials/icons.html.twig` (`aria-hidden="true"`).

### 2. Zéro JavaScript maison

- `storefront.js` est **abandonné** en entier :
  - panier en mémoire → remplacé par les composants Live existants (badge dans l'en-tête, lien vers `/panier`) ;
  - fiche rapide en `<dialog>` → remplacée par le lien vers la fiche produit `/catalogue/{id}` (carte entièrement cliquable) ;
  - recherche, filtre et tri côté client → **côté serveur** (§ 3), seule façon de couvrir tout le catalogue paginé ;
  - repli d'image en erreur → fond et texte de remplacement en CSS derrière l'image.
- Aucun contrôleur Stimulus nouveau : le tri se valide par un bouton (pas de soumission automatique au `change`, conforme au critère WCAG 3.2.2). Turbo Drive rend la navigation fluide.

### 3. Recherche et tri du catalogue côté serveur

- `App\Dto\CatalogueQuery` (readonly, `#[MapQueryString]`) reçoit deux paramètres :
  - `q` : `?string`, `#[Assert\Length(max: 100)]` ; méthode `searchTerm(): ?string` (trim, espaces multiples réduits, `null` si vide) ;
  - `tri` : `App\Enum\CatalogueSort` (`string` BackedEnum : `nom` (défaut, ordre actuel), `prix-croissant`, `prix-decroissant`, `nouveautes`), avec `label()` en français. Une valeur inconnue répond **404**, comme `page=0`.
- `ProductRepository::paginateActive(int $page, int $perPage, ?Category $category = null, ?string $search = null, CatalogueSort $sort = CatalogueSort::Name)` : nouveaux paramètres **optionnels en fin de signature** (appels existants inchangés). Recherche `LIKE` sur `p.name`, `b.name`, `c.name`, motif `'%'.addcslashes($terme, '%_\\').'%'` (jokers neutralisés). Tri : `p.priceInCents` ou `p.createdAt`, toujours départagé par `p.id`. La collation MariaDB par défaut, insensible à la casse et aux accents, doit permettre à « flute » de trouver « Flûte » ; un test le vérifie.
- La pagination conserve `categorie`, `q` et `tri` ; les puces de catégorie conservent `q` et `tri`.
- Les familles `woodwind`/`bass` du design ne sont **pas** modélisées : le filtre porte sur les **13 catégories réelles** (`Category`), en puces (liens `?categorie=<slug>`, `aria-current="page"` sur la puce active).

### 4. En-tête, mise en page et contenu

- `base.html.twig` : lien d'évitement « Aller au contenu », en-tête du design (marque + icône `mark`, navigation principale « Accueil » / « Catalogue », outils à droite). **Les catégories quittent l'en-tête** (13 liens, illisible sur mobile) : elles apparaissent en puces sur l'accueil et le catalogue.
- La recherche de l'en-tête est un **lien** (icône loupe, `aria-label`) vers le formulaire du catalogue (`/catalogue#recherche`), pas un second formulaire : un seul formulaire de recherche, et le décompte `form button` de la page de paiement (test) reste à 3.
- `<main id="contenu">` ne porte plus `.container` : un bloc Twig `hero` (vide par défaut) s'insère entre les messages flash et le contenu, pour un héros pleine largeur sur l'accueil ; le contenu des autres pages reste dans `.container`.
- Nom de la boutique : **« Souffle & Anche » conservé** (nom actuel du site, des emails, de l'admin et du README) ; « Aperture Winds » n'est pas repris tant que l'utilisateur ne l'a pas choisi (§ 9).
- Textes du design traduits et adaptés (instruments à vent, Belgique) ; prix toujours par `|price` (centimes affichés même pour un montant rond : le design les masque, on garde un format unique et les assertions existantes) ; ligne de détail de la carte = catégorie · marque.

### 5. Images

- `hero.webp` et `favicon.png` → **`assets/images/`** (AssetMapper, URL versionnées, `{{ asset('images/hero.webp') }}`) ; le favicon émoji en `data:` est remplacé par `<link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">`. Héros : `width`/`height` explicites, `fetchpriority="high"`, `alt=""` (décoratif).
- Photos d'instruments → **`public/uploads/products/demo/`** (versionné, chargé par Liip), sous le nom du slug de catégorie : `flutes-traversieres.webp` (flute), `clarinettes.webp`, `saxophones.webp`, `trompettes.webp`, `tubas-euphoniums.webp` (euphonium) et `tuba.webp` (produit « Conn 20J tuba »). `AppStory` utilise une table `slug → fichier` (webp si disponible, sinon le `.png` actuel) et une surcharge par produit pour le tuba.
- Les **`.png` existants sont conservés** (catégories sans photo, snapshots `OrderItem.productImage` déjà en base, test `demo/cors.png`). Pas de conversion PNG → WebP.
- Nouveau filtre Liip **`product_card`** : `thumbnail { size: [708, 506], mode: outbound }`, qualité 82, pour les cartes (rapport 1,4 du design) ; `product_thumbnail` (300×300, lignes de panier/commande) et `product_detail` inchangés.

### 6. Polices

- **Aucun appel à Google Fonts.** Les deux familles sont sous **SIL Open Font License 1.1** (auto-hébergement et redistribution permis, licence jointe). Elles sont auto-hébergées dans `assets/fonts/` **quand l'utilisateur aura déposé les fichiers** ; d'ici là, pile de secours (`Georgia, "Times New Roman", serif` pour les titres, `system-ui, -apple-system, "Segoe UI", Roboto, sans-serif` pour le texte).
- Les `@font-face` ne sont ajoutés **qu'une fois les fichiers présents** (mode `strict` d'AssetMapper). `font-display: swap`, sous-ensemble `latin` seul (couvre le français, `œ`, `€`, U+202F) ; préchargement du seul fichier de texte.

### 7. Tests : contrat de balisage à préserver

Classes et textes vérifiés par les tests fonctionnels, à garder : `.product-grid`, `.product-card`, `h1` (nom du produit, référence de commande), `.product-price-large`, `.user-nav` contenant « Connexion », « Inscription », « Mon compte », `.user-nav .logout-form` (« Déconnexion »), `.user-nav .cart-badge`, `a[href="/admin"]` (« Back-office »), `.cart-table`, `.cart-qty`, `.cart-totals`, `.cart-total-value`, `.checkout-summary` (et `.checkout-summary .cart-total-value`), `.account-details`, `.flash-success`/`.flash-error`/`.flash-warning`, `a[href="/commander"]`, `a[href*="/suivi"]`, `a[href="/commande/{id}/payer"]`, `img[src*="/media/cache/"][src*="demo/cors.png"]` sur l'accueil, exactement **3** `form button` sur `/paiement/{id}` pour un invité, textes « Votre panier est vide. », « Simuler Succès/Échec/Abandon », libellés de statut, `aria-label` « N article(s) dans le panier » du badge.

### 8. Hors périmètre

- **Emails** : les clients de messagerie ignorent les feuilles externes et les polices web et exigent des styles en ligne (ni `twig/cssinliner-extra` ni `inky` installés). Leur habillage est un chantier distinct ; ils restent inchangés.
- Back-office EasyAdmin (thème propre).

## Alternatives écartées

- **Copier `design/symfony/` tel quel** (`public/storefront/`, `storefront.js`) : contourne AssetMapper (pas de versionnement), duplique l'en-tête de `base.html.twig`, fait cohabiter deux feuilles et un panier en mémoire contraire à la règle des composants Live.
- **Recherche/tri en JavaScript client** (ou en Live Component) : ne couvre que la page affichée du catalogue paginé ; un `LiveComponent` de catalogue serait possible mais plus lourd qu'un formulaire GET, sans gain fonctionnel, et perdrait les URL partageables.
- **Fiche rapide en `<dialog>` piloté par Stimulus** : doublon de la fiche produit, ajout au panier à re-câbler dans une modale ; écarté pour rester sans JS maison.
- **Champ `family` sur `Category`** (bois / cuivres / accessoires) pour reproduire les deux filtres du design : migration et choix produit non demandés ; les 13 catégories suffisent. Réversible plus tard.
- **Google Fonts par CDN** : interdit par les règles du front (et fuite d'adresse IP des visiteurs vers un tiers).
- **Remplacer les `.png` de démo par des `.webp`** sous le même nom ou les supprimer : casserait les snapshots `OrderItem.productImage` et le test `demo/cors.png`.
- **Filtre Liip unique converti en WebP (`format: webp`)** : gain marginal, change les chemins de cache ; inutile à ce stade.

## Conséquences

- Aucune migration, aucune entité modifiée, workflow `order_process`, événements, `PaymentGatewayInterface`, montants et snapshots inchangés.
- Nouveaux fichiers : `App\Enum\CatalogueSort`, `templates/_partials/icons.html.twig`, `assets/images/{hero.webp,favicon.png}`, six `.webp` dans `public/uploads/products/demo/`, puis `assets/fonts/**` quand fournis. `CategoryNavExtension` reste utilisée (puces), plus dans l'en-tête.
- Les images de démo deviennent hétérogènes (photos pour 5 catégories, visuels génériques pour 8) tant que d'autres photos ne sont pas fournies.
- Recharger les fixtures pour voir les nouvelles images (`doctrine:fixtures:load -n`).

## 9. Points ouverts (choix de l'utilisateur)

- Nom de la boutique : « Souffle & Anche » (conservé) ou « Aperture Winds » du design.
- Provenance et licence des images `.webp` et du favicon de l'export Figma Make : à confirmer avant toute mise en ligne publique (préproduction comprise).
- Fichiers de polices à déposer (liste dans le plan d'intégration) ; à défaut, la pile système reste en place.
- Photos pour les 8 catégories sans visuel réel (hautbois, bassons, trombones, cors, harmonicas et flûtes à bec, anches, becs et embouchures, étuis et accessoires).
- Textes d'accroche du héros (proposés en français, à valider).
