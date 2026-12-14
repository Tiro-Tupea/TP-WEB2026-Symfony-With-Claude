# Traduction — lot 3 : gabarits Twig publics (ADR 0006)

- **Date** : 2026-12-14 11:53
- **Branche** : features/18-traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de la mémoire |
| dev-symfony | sonnet | Textes de tous les gabarits publics passés en clés `messages` (fr identique à l'existant, en rédigé), pluriels ICU, enums via `|trans`, dates via `format.date`/`format.datetime`, bloc `meta_description` ; aucun fichier PHP touché ; 666 tests verts |
| testeur | sonnet | `TraductionPagesTest` (17 tests) : fumée `/en` sur 11 pages, enums et formats, pluriels ICU, sélecteur, composants Live en `en` ; aucun bug de production |
| verificateur | haiku | OK : 683 tests / 3475 assertions, lints, `debug:translation en --only-missing` vide, PHPStan niveau 8, PHP-CS-Fixer |

**Échecs et reprises** : un échec isolé et non reproduit pendant le travail de `testeur` (deux suites PHPUnit lancées en parallèle sur la même base `app_test`) ; 9 exécutions complètes vertes ensuite, et suite verte chez `verificateur`.

## Fichier(s) modifié(s)

- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `templates/base.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/product/index.html.twig` — modifié
- `templates/product/show.html.twig` — modifié
- `templates/cart/index.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `templates/security/register.html.twig` — modifié
- `templates/_partials/locale_switcher.html.twig` — modifié
- `templates/_partials/product_card.html.twig` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/components/CartBadgeComponent.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `tests/Functional/Controller/TraductionPagesTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_11-53_Traduction-lot-3-gabarits-publics.md` — créé

## Résumé des changements

- Clés par page (`common`, `meta`, `layout`, `locale_switcher`, `home`, `catalogue`, `product`, `cart`, `checkout`, `order`, `payment`, `account`, `security.login/register`) ; ajout de `format.date`.
- Pluriels ICU en `en` (compteur du catalogue, sous-total, badge) ; badge `fr` gardé « {count} article(s) dans le panier » (texte vérifié par `CartTest`).
- Titre du héros scindé en deux clés pour éviter `|raw` ; meta description ajoutée (défaut + accueil).
- Sélecteur : `aria-label` « Langue »/« Language », liens « FR »/« EN » avec `aria-label` « Français »/« English ».
- Restes de français en `en`, hors périmètre : flashs, messages Live produits en PHP, erreurs de validation, libellés des FormTypes (lot 4) ; emails (lot 5) ; contenu produit et admin (voulu).

## Raison

Lot 3 de l'ADR 0006.

## Vérification

`verificateur` : **OK** — 683 tests, 3475 assertions ; `lint:container`, `lint:twig`, `lint:yaml`, `lint:translations`, `debug:translation en --only-missing --domain=messages` (vide), PHPStan niveau 8 et PHP-CS-Fixer sans erreur.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « À faire » mis à jour.

## Message de commit proposé

```
feat: traduction anglaise des gabarits Twig publics (ADR 0006, lot 3)
```
