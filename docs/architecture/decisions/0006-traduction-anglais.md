# 0006 — Traduction de l'interface publique en anglais (préfixe de locale `/fr` et `/en`)

- **Date** : 2026-12-14
- **Statut** : accepté (2026-12-14 ; choix utilisateur du § 10 tranchés, correctifs d'audit au § 11)
- **Périmètre** : front public (gabarits Twig hors `admin/`, composants Live, formulaires, messages de validation, flashs, exceptions affichées, libellés d'enums, emails transactionnels). Le back-office EasyAdmin reste en français et sans préfixe. Le contenu en base (noms et descriptions des produits, catégories, marques) reste en français.
- **S'appuie sur** : [ADR 0003](0003-panier-checkout-workflow.md) (composants Live, checkout, URL signées de suivi), [ADR 0004](0004-back-office.md) (email d'expédition après commit, back-office), [ADR 0005](0005-integration-design.md) (zéro JS maison, tri `CatalogueSort`).

## Contexte

Élément « Plus tard » de `PLAN.md`. Choix de l'utilisateur (2026-12-14) : français (défaut) et anglais ; **interface seulement** ; **aucune migration** ; URL préfixées `/fr/…` et `/en/…` sur le front public.

État constaté du code :
- `framework.default_locale: fr` et `enabled_locales: ['fr', 'en']` sont déjà posés (`config/packages/translation.yaml`) ; seul `translations/security.fr.yaml` existe (surcharges du domaine `security`, la page de connexion utilise déjà `error.messageKey|trans(error.messageData, 'security')`).
- Toutes les routes publiques sont des attributs `#[Route]` importés par `config/routes.yaml` (`resource: routing.controllers`) ; les routes EasyAdmin passent par le chargeur `easyadmin.routes` (`#[AdminDashboard]`, `#[AdminRoute]`) et ne sont donc **pas** concernées par cet import. Live : `config/routes/ux_live_component.yaml` (`/_components`), Liip : `/media/cache/…`, profiler : `/_wdt`, `/_profiler`, erreurs dev : `/_error`.
- Textes en dur en français : ~690 lignes de gabarits publics, flashs dans 4 contrôleurs (`RegistrationController`, `CheckoutController`, `OrderController`, `FakePaymentController`), messages de `CartException`, `PaymentException`, `CartChangedException` (problèmes construits dans `OrderPlacer`), notices de `CartSummary` (`CartService::getSummary()`), erreurs des composants Live (`CartLiveComponent::$error`, `AddToCartButtonComponent`), libellés des formulaires `CheckoutFormType`/`RegistrationFormType`, `message:` des contraintes (DTO `CheckoutData`, `RegistrationData`, `InputRules`, `User` `UniqueEntity`, DTO admin), `label()` des enums `OrderStatus`, `CatalogueSort`, `VatRate`, sujets des emails dans `OrderPaidSubscriber`/`OrderShippedSubscriber`, format de date `d/m/Y à H:i` dans les gabarits, filtre `|price` au format belge.
- `access_control` : `^/admin` et `^/compte` (ce dernier deviendrait **inopérant** avec un préfixe s'il n'était pas réécrit ; `AccountController` porte heureusement aussi `#[IsGranted('ROLE_USER')]`).
- Les fixtures (`OrderFactory::payee()`) appliquent `pay` en CLI : `OrderPaidSubscriber` génère alors l'URL de suivi signée **hors requête** — avec une route dont `_locale` devient obligatoire, cela lèverait `MissingMandatoryParametersException`.
- `LiveControllerAttributesCreator` génère l'URL du composant via le routeur ; le `LocaleListener` de Symfony recopie la locale de la requête dans le contexte du routeur (`_locale`). `TestLiveComponent::setRouteLocale()` existe et filtre `_locale` s'il est nul.
- `TemplatedEmail::locale()` existe ; `BodyRenderer` rend alors le gabarit dans `LocaleSwitcher::runWithLocale()`, qui positionne aussi `_locale` dans le contexte du routeur. Avec Messenger (prod, `async`), `Mailer::send()` (Symfony Mailer 7.4) ne rend qu'un **clone** du message lors de l'événement `MessageEvent` « queued » ; l'**original non rendu** est placé dans la file (`SendEmailMessage`) et **rendu par le worker**, hors requête. La langue reste correcte : `TemplatedEmail::__serialize()` conserve `locale` et `BodyRenderer` rend dans `LocaleSwitcher::runWithLocale()`. En revanche, le contexte Twig (`context`) est sérialisé tel quel dans `messenger_messages` et relu par le worker (voir § 11, M1). En dev/test (transport `sync`), le rendu a lieu dans la requête.
- ~17 fichiers de tests fonctionnels appellent des URL en dur (`'/commande/'`, `'/compte'`, `'/'`, `'/connexion'`, `'/panier'`, `'/catalogue'`, `'/paiement/'`, `'/commander'`, `'/inscription'`, `'/deconnexion'`) et ~25 `assertResponseRedirects` ; ~110 assertions portent sur du texte français.

## Décision

### 1. Routage : préfixe d'import

- `config/routes.yaml` : l'import `controllers` reçoit `prefix: '/{_locale}'`, `requirements: { _locale: '%app.locale_requirement%' }` et `trailing_slash_on_root: false` (accueil = `/fr`, `/en` ; `/fr/` est redirigé par le routeur). **Pas** de `defaults: { _locale: fr }` sur cet import : un défaut sur le paramètre final de l'accueil rendrait `/` équivalent à `/{_locale}` et ferait générer `/` pour `app_home` en français.
- Paramètre `app.locale_requirement: 'fr|en'` dans `config/services.yaml`, tenu cohérent avec `framework.enabled_locales` par un test unitaire.
- Les **slugs restent en français** dans les deux langues (`/en/panier`, `/en/commande/{id}/suivi`, `/en/paiement/{id}/succes`), ainsi que les paramètres de requête (`categorie`, `q`, `tri=prix-croissant`) : URL stables, aucune route dupliquée, tests limités au préfixe.
- **Non préfixés** : `/admin` (chargeur EasyAdmin distinct, locale = défaut `fr`), `/media/cache` (Liip), `/_wdt`, `/_profiler`, `/_error`, et les futurs webhooks Stripe (composant `Webhook`, import dédié `/webhook` à **ne pas** placer sous l'import `controllers`).
- **Composants Live** : `config/routes/ux_live_component.yaml` passe à `prefix: '/{_locale}/_components'`, avec les mêmes `requirements` et `defaults: { _locale: fr }` (ici sans risque : `_locale` n'est pas le dernier paramètre ; le défaut ne sert qu'à la génération hors requête et dans les tests Live sans `setRouteLocale()`). L'URL du composant est générée avec la locale du contexte (page `/en/…` → `/en/_components/…`), le `LocaleListener` positionne la locale de la requête Live, les re-rendus et actions restent donc dans la bonne langue sans code spécifique.

### 2. Racine `/`

- Route `app_root` (`GET /`) déclarée **en YAML** dans `config/routes.yaml` (hors import préfixé) vers un contrôleur invocable `App\Controller\LocaleRedirectController` sans attribut `#[Route]` : `302` vers `app_home` dans `Request::getPreferredLanguage(enabled_locales)` (repli `fr` sans en-tête `Accept-Language`), en-tête `Vary: Accept-Language`. Pas de `301` (la cible dépend du client et resterait en cache navigateur).
- Aucune redirection des anciennes URL non préfixées (`/catalogue`, `/commande/{id}/suivi?…`) : rien n'est déployé, et une redirection d'URL signée invaliderait la signature. Elles répondent 404.
- **Aucune mémorisation** de la langue (ni session, ni cookie) : l'URL fait foi, la session n'est toujours pas démarrée pour les anonymes en simple lecture.

### 3. Sécurité

- `access_control` : `^/compte` devient `^/(?:fr|en)/compte` (régression silencieuse sinon) ; `^/admin` inchangé. `#[IsGranted]` sur les contrôleurs conservés (défense en profondeur).
- `form_login` (`login_path`/`check_path: app_login`), `logout` (`path: app_logout`, `target: app_home`), `default_target_path: app_home` restent des **noms de route** : `HttpUtils` compare `_route` (les deux préfixes fonctionnent) et génère avec la locale courante. Un anonyme sur `/en/compte` est renvoyé vers `/en/connexion`, puis ramené sur `/en/compte` (cible mémorisée = URL complète).
- Limiteurs (connexion, inscription, checkout IP et email) : clés par IP/identifiant/email, indépendantes du chemin ; inchangés. CSRF (stateless et de session) : identifiants de jetons inchangés.
- **URL signées** : la signature couvre le chemin, donc la locale. `OrderTrackingUrlGenerator::generate(Order $order, ?string $locale = null, ?\DateTimeImmutable $expiresAt = null)` passe `_locale` **explicitement** (`$locale ?? LocaleSwitcher::getLocale()`), ce qui règle aussi l'appel hors requête (fixtures, CLI). Sur une page signée, le sélecteur de langue **re-signe** l'URL de l'autre langue avec la **même** `_expiration` (après `UriSigner::checkRequest()`), sans jamais prolonger la validité.
- `nginx`/Caddy : aucune règle par chemin à modifier (`location /` générique).

### 4. Locale des emails (sans migration)

- Locale d'un email = **locale courante au moment de l'envoi** (`LocaleSwitcher::getLocale()`), fixée sur le message par `TemplatedEmail::locale()` ; sujet traduit avec cette locale explicite ; URL de suivi générée dans cette locale.
  - Confirmation de paiement : envoyée pendant la requête `POST /{_locale}/paiement/{id}/succes` → langue de l'acheteur.
  - Expédition : déclenchée depuis `/admin` (non préfixé), langue du client inconnue → email **bilingue FR + EN** (choix utilisateur, § 10) : sujet bilingue, gabarit rendu en `fr` puis en `en` dans un même message (`LocaleSwitcher::runWithLocale()` ou deux blocs traduits avec locale explicite), lien de suivi invité en `fr`.
  - CLI / fixtures : défaut `fr`.
- Écartés : stocker la locale sur `Order` ou `User` (migration interdite), la déduire d'un champ existant (détournement de données).

### 5. Fichiers de traduction

- Emplacement `translations/`, format **YAML**, **clés sémantiques** imbriquées (`nav.catalogue`, `catalogue.result_count`, `checkout.form.postal_code`, `flash.checkout.cart_empty`, `cart.error.full`, `enum.order_status.paid`…), un fichier par domaine et par langue, `fr` et `en` **à parité stricte**.
- Domaines :
  - `messages+intl-icu.{fr,en}.yaml` : gabarits, libellés de formulaires, flashs, exceptions affichées, enums. Format **ICU** (paramètres nommés `{reference}`, pluriels `{count, plural, one {# produit} other {# produits}}`) — l'extension `intl` est présente dans l'image PHP.
  - `emails+intl-icu.{fr,en}.yaml` : sujets et corps des emails (`{% trans_default_domain 'emails' %}`).
  - `validators.{fr,en}.yaml` : messages `message:` des contraintes, en format **classique** (les contraintes passent `{{ limit }}`, `{{ value }}`, incompatibles avec ICU). Les contraintes sans `message:` gardent les traductions natives de Symfony.
  - `security.fr.yaml` : inchangé (les clés sources du composant sont déjà en anglais, pas de `security.en.yaml`).
- Repli du traducteur : défaut Symfony (`fr`). Les clés manquantes en anglais sont détectées par les tests (§ 9), pas par l'affichage.
- **Flashs** : traduits **à l'ajout** (contrôleur, `TranslatorInterface` injecté) ; la session ne stocke que des chaînes ; les gabarits affichent `{{ message }}` sans `|trans` (pas de double traduction).
- **Exceptions affichées** (`CartException`, `PaymentException`, `CartChangedException`, `EmptyCartException`) : implémentent `Symfony\Contracts\Translation\TranslatableInterface` (clé + paramètres, domaine `messages`) ; `getMessage()` reste en français pour les journaux. `CartChangedException` porte une liste de `TranslatableMessage`. Les exceptions internes (`LogicException`, `DomainException` d'entités, back-office) restent non traduites.
- **Notices du panier** : `CartSummary::$notices` devient `list<TranslatableInterface>` (`TranslatableMessage`), affichées par `{{ notice|trans }}`. Erreurs des composants Live : traduites à l'action par `TranslatorInterface` (locale de la requête Live).
- **Formulaires** : `label`, `help`, `placeholder` = clés (`translation_domain` par défaut `messages`).

### 6. Enums

- `OrderStatus`, `CatalogueSort`, `VatRate` implémentent `TranslatableInterface` : `trans()` renvoie `$translator->trans('enum.<enum>.'.$this->value, [], 'messages', $locale)`. Gabarits publics : `{{ order.status|trans }}`, `{{ sort|trans }}`, `{{ product.vatRate|trans }}`.
- `label()` est **conservé** (français) pour EasyAdmin, les messages d'exception et les journaux : le back-office est hors périmètre.

### 7. Formats

- `|price` reste en **arithmétique entière** (aucun `float`, pas de `NumberFormatter::formatCurrency()` qui prend un `float`). La locale est lue dans `LocaleSwitcher` (suit la requête et `runWithLocale()` des emails) : `fr` → `1 234,56 €` (U+202F, U+00A0, inchangé), `en` → `€1,234.56`. Un paramètre facultatif `price(locale)` permet de forcer.
- Dates : le format passe par une clé (`format.datetime` : `d/m/Y à H:i` / `d/m/Y \a\t H:i`), fuseau `Europe/Brussels` inchangé. Pas de noms de mois (PHP `date()` ne les localise pas) ; pas de `twig/intl-extra` ajouté.
- `<html lang="{{ app.request.locale }}">` ; `<link rel="alternate" hreflang="fr|en|x-default">` dans `<head>` (mêmes URL que le sélecteur).

### 8. Sélecteur de langue

- Extension Twig `App\Twig\LocaleSwitcherExtension`, fonction `locale_alternates(): array<string, string>` (locale → URL) :
  - route courante (`_route`) et paramètres (`_route_params`) avec `_locale` remplacé ; query string conservée pour les requêtes `GET` (sauf `_hash`, `_expiration`) ;
  - page signée valide : re-signature avec la même expiration (§ 3) ;
  - pas de route, route sans `_locale` (pages d'erreur, `/admin`) ou requête non `GET` : accueil de chaque langue.
- Partial `templates/_partials/locale_switcher.html.twig` dans l'en-tête : deux liens texte (`FR` / `EN`), `hreflang`, `lang`, `aria-current` sur la langue active, `data-turbo="false"` (rechargement complet pour mettre à jour `<html lang>` et `<head>`), **aucun JS maison** (ADR 0005).

### 9. Tests

- **Existants** : remplacement mécanique des URL en dur par la version `/fr/…` (`'/'` → `'/fr'`, `'/compte'` → `'/fr/compte'`, motifs `sprintf('/commande/%s', …)` → `'/fr/commande/%s'`, `assertResponseRedirects('/connexion')` → `'/fr/connexion'`), y compris dans les URL signées construites à la main ; les assertions de texte français restent valables (locale `fr`). URL `/admin/…` et `/media/cache/…` inchangées. Tests Live (`createLiveComponent`) : inchangés grâce au défaut `_locale: fr` de l'import Live ; un cas `setRouteLocale('en')` ajouté.
- **Nouveaux** :
  - routage : `/` → `302 /fr` sans en-tête, `/en` avec `Accept-Language: en-GB,en;q=0.9`, `Vary` présent ; `/de/catalogue` et `/catalogue` → 404 ; `/fr/` → redirection vers `/fr` ; cohérence `app.locale_requirement` ↔ `enabled_locales` ;
  - sécurité : anonyme sur `/fr/compte` et `/en/compte` → `/{locale}/connexion` ; connexion depuis `/en/connexion` → retour en anglais ; déconnexion → accueil de la même langue ; `/admin` toujours protégé ;
  - sélecteur : liens présents, query conservée (`/en/catalogue?tri=prix-croissant&q=…`), page de suivi signée : URL de l'autre langue valide (200) et même `_expiration`, signature altérée → refus ;
  - traductions : test de **parité** des catalogues `fr`/`en` par domaine (`messages`, `emails`, `validators`) via `TranslatorBagInterface::getCatalogue()` ; chaque cas d'enum traduit dans les deux langues ; chaque exception traduisible a sa clé ;
  - fumée anglaise : chaque page publique en `/en/…` (accueil, catalogue, fiche, panier, checkout, connexion, inscription, commande, paiement, compte) contient un libellé anglais attendu ; composant Live en `en` ; email de confirmation en anglais quand payé depuis `/en/…`, email d'expédition bilingue FR + EN (sujet et corps) ; `|price` en `en` ; fixtures chargées sans erreur (URL de suivi hors requête) ;
  - outillage dans `verificateur` : `lint:translations` et `debug:translation en --only-missing` (code de sortie non nul si clé manquante ; les clés dynamiques — enums, exceptions — sont couvertes par le test de parité).

## Alternatives écartées

- **Slugs traduits** (`/en/cart`, `/en/order/{id}/tracking`) : routes localisées (`path: {fr: …, en: …}`) possibles mais doublent la surface d'URL à tester et à re-signer ; aucun bénéfice demandé. Réversible.
- **Locale en session ou en cookie, sans préfixe** : contraire au choix utilisateur, démarre une session pour les anonymes, URL non partageables par langue.
- **Redirection fixe `/` → `/fr`** : plus simple, mais la négociation `Accept-Language` coûte une ligne et sert directement les anglophones ; écartée de justesse (voir § 10).
- **Préfixe aussi sur `/admin`** : back-office hors périmètre, chargeur EasyAdmin distinct.
- **Clés = texte source français** : clés instables à chaque retouche de libellé, longues, mêlées au balisage ; les clés sémantiques permettent la parité stricte.
- **XLIFF** : outillage de traducteurs non requis ; YAML plus lisible en revue.
- **Traduire les flashs à l'affichage** (`TranslatableMessage` en session) : objets sérialisés en session, double chemin d'affichage ; aucun gain puisque la redirection garde la même locale.
- **Stocker la locale sur la commande** pour les emails : migration interdite.
- **`NumberFormatter` / `twig/intl-extra`** pour les prix : passage par `float`, interdit.
- **Langue des données produit** (`Product.name` traduit, Gedmo/Knp Translatable) : hors périmètre et migration.

## Conséquences

- **Aucune migration**, aucune entité modifiée ; workflow `order_process`, transitions, événements `completed.pay`/`completed.ship`, `PaymentGatewayInterface`, montants en centimes, UUIDv7 et snapshots `OrderItem` inchangés. `FakePaymentGateway::startPayment()` génère son URL avec la locale courante (aucun changement de signature).
- Nouveaux fichiers : `App\Controller\LocaleRedirectController`, `App\Twig\LocaleSwitcherExtension`, `templates/_partials/locale_switcher.html.twig`, `translations/{messages+intl-icu,emails+intl-icu,validators}.{fr,en}.yaml`.
- Modifiés : `config/routes.yaml`, `config/routes/ux_live_component.yaml`, `config/services.yaml`, `config/packages/security.yaml`, enums, `PriceExtension`, `OrderTrackingUrlGenerator`, exceptions du panier et du paiement, `CartService`/`CartSummary`, `OrderPlacer`, composants Live, formulaires, DTO, `User` (`UniqueEntity`), contrôleurs publics, abonnés d'emails, tous les gabarits publics et emails, ~17 fichiers de tests.
- Toute URL publique antérieure (Mailpit, favoris) devient 404 ; les liens de suivi déjà envoyés en dev cessent de fonctionner.
- Les futurs développements Stripe devront générer leurs URL de retour dans la locale courante et déclarer le webhook hors préfixe.
- Une page d'erreur atteinte sur une URL non routée (ex. `/en/catalogue/pas-un-uuid`) s'affiche en français (pas d'attribut `_locale`) : limitation acceptée.
- Les correctifs d'audit du § 11 complètent les §§ 3, 4 et 8.

## 10. Points ouverts (choix de l'utilisateur)

Tranchés par l'utilisateur le 2026-12-14 :
- Email d'expédition déclenché depuis l'admin : **bilingue FR + EN** dans un même message (sans migration ; sujet bilingue, corps FR puis EN, lien de suivi invité en `fr`). Les emails envoyés pendant une requête du front (paiement) restent dans la locale courante.
- Format monétaire anglais : **`€1,234.56`** (calcul toujours en entiers).
- Racine `/` : **négociation `Accept-Language`**, repli `fr`.

Restent ouverts :
- Relecture humaine des traductions anglaises (rédigées par l'agent).
- Slugs anglais (`/en/cart`) : non prévus, à rouvrir si souhaité.

## 11. Correctifs d'audit (2026-12-14)

Audit de sécurité des lots 1 à 5 ; décisions retenues, appliquées par `dev-symfony` :

- **M1 — Contexte des emails = instantané scalaire.** Les emails de paiement et d'expédition ne reçoivent plus l'entité `Order` dans leur contexte Twig, mais un **instantané scalaire de la commande (DTO readonly)** construit au moment de l'envoi : référence, dates, adresse, lignes (nom, marque, quantité, prix unitaire et totaux en centimes `int`), totaux HT/TVA/TTC, port, URL de suivi déjà générée. Raisons : en `async`, le contexte est sérialisé dans `messenger_messages` puis rendu par le worker ; l'entité y arrive avec une collection `items` non initialisée (email d'expédition **sans articles**) et ses données personnelles (client, adresse, relations) seraient sérialisées en base. L'instantané ne contient que ce que le gabarit affiche. Test attendu : rendu correct après un cycle `serialize()`/`unserialize()` du `TemplatedEmail`.
- **F1 — `access_control` aligné sur les locales.** La règle de `^/compte` est construite à partir de `%app.locale_requirement%` (`^/(?:%app.locale_requirement%)/compte`) ; si le paramètre n'est pas résolu à cet endroit de la configuration de sécurité, la règle reste écrite en dur et un **test de cohérence** vérifie qu'elle couvre chaque locale de `framework.enabled_locales` (ajouter une langue sans mettre à jour la règle doit faire échouer la suite).
- **F2 — Pas de `|raw` sur un texte traduit non échappé.** Dans les gabarits d'emails (et plus largement), aucune chaîne traduite ne sort en `|raw` ; si un balisage est nécessaire autour d'une valeur dynamique, les paramètres sont échappés **avant** traduction (`|e`) et seul le résultat ainsi construit peut être marqué sûr. Les paramètres issus de saisies (noms, adresse, référence) ne doivent jamais pouvoir injecter de HTML.
- **I1 — Sélecteur de langue : query en liste blanche.** `locale_alternates()` ne recopie que les paramètres de requête attendus par les pages publiques (`categorie`, `q`, `tri`, `page`), plus `_expiration` sur la page de suivi signée ; tout autre paramètre est abandonné (pas de réflexion de paramètres arbitraires dans les liens, `hreflang` compris).
- **I2 — Re-signature restreinte.** La re-signature de l'URL de l'autre langue n'a lieu que pour la **route de suivi** (`/commande/{id}/suivi`), seulement si la requête courante porte une signature valide **et** un paramètre `_expiration` ; la même expiration est reprise, jamais prolongée. Une URL signée sans expiration n'est jamais re-signée (le sélecteur pointe alors vers l'accueil de chaque langue) : le sélecteur ne peut pas servir d'oracle de signature pour d'autres routes ni produire de lien permanent.

Conséquences : aucune migration ; les gabarits d'emails lisent l'instantané au lieu de l'entité ; tests ajoutés pour M1 (sérialisation), F1 (cohérence des locales), I1 (paramètre inconnu abandonné) et I2 (pas de re-signature sans `_expiration` ni hors route de suivi).
