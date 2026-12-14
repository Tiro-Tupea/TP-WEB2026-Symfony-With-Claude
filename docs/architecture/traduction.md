# Traduction de l'interface : guide

Décision et périmètre : [ADR 0006 — Traduction anglaise](decisions/0006-traduction-anglais.md). Vue d'ensemble du routage et de la sécurité : [overview.md, section Internationalisation](overview.md#internationalisation).

Périmètre : interface publique en **français** (`fr`, défaut) et **anglais** (`en`). Le back-office `/admin` et le contenu en base (noms, descriptions, marques, catégories) restent en français.

Toutes les commandes s'exécutent dans le conteneur `php` :

```bash
docker compose exec php php bin/console <commande>
```

## 1. Où mettre un texte

| Texte | Emplacement | Utilisation |
|---|---|---|
| Gabarit public, libellé de formulaire, flash, erreur, enum | `translations/messages+intl-icu.{fr,en}.yaml` (domaine `messages`) | Twig : `{{ 'catalogue.result_count'\|trans({count: page.total}) }}` ; formulaire : `'label' => 'form.first_name'` ; contrôleur : `$this->translator->trans('flash.welcome', ['name' => …])` |
| Sujet ou corps d'un email | `translations/emails+intl-icu.{fr,en}.yaml` (domaine `emails`) | Gabarit : `{% trans_default_domain 'emails' %}` ; code : `trans('email.confirmation.subject', [...], 'emails', $locale)` |
| Message d'une contrainte de validation (`message:`) | `translations/validators.{fr,en}.yaml` (domaine `validators`) | `#[Assert\NotBlank(message: 'email.required')]` |
| Message d'authentification | `translations/security.fr.yaml` (surcharge française seule) | Message fourni par Symfony en anglais |
| Exception affichée à l'utilisateur | Clé du domaine `messages` | Classe qui implémente `TranslatableInterface` et utilise `App\Translation\TranslatableExceptionTrait` |
| Libellé d'un enum public | `enum.<enum>.<valeur>` dans `messages` | Méthode `trans()` de l'enum, puis `{{ order.status\|trans }}` |

Les gabarits affichent les flashs avec `{{ message }}`, sans `|trans` : la traduction est faite à l'ajout du flash, dans le contrôleur. La session ne stocke que des chaînes.

## 2. Conventions de nommage

- **Clés sémantiques** en `snake_case`, imbriquées par zone : `layout.cart`, `catalogue.result_count`, `checkout.*`, `enum.order_status.paid`, `error.cart.full`, `notice.cart.reduced`, `feedback.cart.added`, `flash.welcome`. Jamais le texte français comme clé.
- Les préfixes `flash.`, `error.`, `notice.`, `feedback.`, `form.` et la clé `cart.empty` sont **repérés par le balayage de `src/`** (test `ClesTraductionUtiliseesTest`). Une clé de ce type citée dans `src/` doit exister en français **et** en anglais.
- Une clé est ajoutée **dans les deux fichiers** (`fr` et `en`) au même endroit. Les tests de parité échouent sinon.
- Préférer une clé unique avec paramètres (`email.confirmation.intro` avec `{reference}`) à la concaténation de fragments traduits.

## 3. Apostrophes

- **Fichiers `+intl-icu`** (`messages`, `emails`) : une apostrophe affichée s'écrit `''''` dans le YAML entre guillemets simples (un niveau YAML, puis un niveau ICU). Exemple vérifié dans le catalogue : `no_image: 'Pas d''''image'` s'affiche `Pas d'image`.

- **Fichier `validators`** (format classique, sans ICU) : un seul niveau YAML, donc `''` suffit (exemple : `input.address`).

## 4. Pluriels

Format ICU, dans `messages+intl-icu` :

```yaml
result_count: '{count, plural, one {# produit} other {# produits}}'
```

`#` est remplacé par le nombre. Côté Twig : `{{ 'catalogue.result_count'|trans({count: page.total}) }}`. Les catégories `one` et `other` sont fournies en `fr` et en `en`.

## 5. Parité et contrôles

Tests (exécutés par `docker compose exec php php bin/phpunit`) :

| Test | Ce qu'il garantit |
|---|---|
| `tests/Integration/Translation/CataloguesTraductionTest.php` | Mêmes clés en `fr` et en `en` pour `messages+intl-icu`, `emails+intl-icu`, `validators` ; aucune valeur anglaise vide ; messages ICU valides |
| `tests/Integration/Translation/ClesTraductionUtiliseesTest.php` | Chaque clé citée dans `src/` (préfixes ci-dessus, `message:`, constantes `*_MESSAGE`) existe en `fr` et en `en` |
| `tests/Integration/Translation/EnumsTraductionTest.php` | Chaque cas d'enum est traduit en anglais, non vide et distinct de la clé |
| `tests/Unit/Translation/ExceptionsTraduisiblesTest.php` | Chaque exception affichée a sa clé dans les deux langues ; `getMessage()` reste en français |
| `tests/Functional/Controller/TraductionPagesTest.php`, `TraductionMessagesTest.php`, `EmailConfirmationTraduitTest.php` | Pages, flashs, composants Live et emails rendus en anglais |

Les clés dynamiques (enums, exceptions) ne sont pas repérables par balayage : elles sont couvertes par les tests d'enum et d'exception.

Commandes de contrôle :

```bash
# Syntaxe des catalogues (YAML)
docker compose exec php php bin/console lint:translations

# Clés présentes en français et absentes en anglais, par domaine
docker compose exec php php bin/console debug:translation en --only-missing --domain=messages
docker compose exec php php bin/console debug:translation en --only-missing --domain=emails
docker compose exec php php bin/console debug:translation en --only-missing --domain=validators
```

État constaté le 2026-12-14 : `lint:translations` répond `[OK] All translations are valid.` ; `messages` et `emails` n'ont aucune clé manquante ; `validators` en signale 8, toutes du back-office (contraintes de `Product`, `Category`, `Brand` et de l'ajout d'image), hors périmètre.

## 6. Relecture

Les traductions anglaises ont été rédigées sans relecture humaine. Elle reste à faire (ADR 0006, § 10).

## 7. Ajouter une troisième langue (exemple : `de`)

1. **Locales activées** : `config/packages/translation.yaml`, `enabled_locales: ['fr', 'en', 'de']`. `default_locale` reste `fr`. `LocaleRedirectController` (`Accept-Language`) et `LocaleSwitcherExtension` (`locale_alternates()`) lisent cette liste et s'adaptent seuls.
2. **Préfixe d'URL** : `config/services.yaml`, `app.locale_requirement: 'fr|en|de'`. `LocalisationTest::testLocaleRequirementCorrespondAuxLanguesActivees` échoue si les deux valeurs divergent. `config/routes.yaml` et `config/routes/ux_live_component.yaml` utilisent déjà ce paramètre.
3. **Sécurité** : `config/packages/security.yaml`, `access_control` `^/(?:fr|en)/compte` devient `^/(?:fr|en|de)/compte`. Sans ce changement, `/de/compte` n'est protégé que par `#[IsGranted('ROLE_USER')]` de `AccountController` : ne pas s'y fier seul.
4. **Fichiers de traduction** : créer `translations/messages+intl-icu.de.yaml`, `emails+intl-icu.de.yaml`, `validators.de.yaml` avec exactement les clés de `en` (et de `fr`). Ajouter `locale_switcher.de` (libellé du sélecteur).
5. **Code qui nomme les langues** (à adapter à la main) :
   - `src/Twig/PriceExtension.php` : seul `en` bascule en format anglais ; toute autre locale reçoit le format français. Ajouter le format de `de` si nécessaire.
   - `src/EventSubscriber/OrderShippedSubscriber.php` (lignes 94-95 et 107-108) et `templates/emails/order_shipped.{html,txt}.twig` : l'email d'expédition est bilingue FR + EN en dur (deux blocs). Décider s'il reste bilingue ou s'il passe à un bloc par langue.
   - `templates/base.html.twig` : `hreflang="x-default"` pointe sur `fr`.
6. **Tests à étendre** : `CataloguesTraductionTest` (comparaison fr/en seulement, à compléter avec `de`) ; `ClesTraductionUtiliseesTest` (`['fr', 'en']` en dur, lignes 66 et 82) ; `ExceptionsTraduisiblesTest` (ligne 22) ; `LocalisationTest` (ligne 97, boucle `['fr', 'en']`).
7. **Vérifier** :

```bash
docker compose exec php php bin/console lint:translations
docker compose exec php php bin/console debug:translation de --only-missing --domain=messages
docker compose exec php php bin/console debug:translation de --only-missing --domain=emails
docker compose exec php php bin/phpunit
```

Ajouter au passage une fonction de test « fumée » sur `/de/…` si le périmètre le demande. Le sélecteur (`templates/_partials/locale_switcher.html.twig`) affiche déjà toutes les langues de `enabled_locales` sans modification.
