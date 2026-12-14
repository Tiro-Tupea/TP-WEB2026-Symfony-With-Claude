# Traduction — lot 1 : préfixe de locale, racine, sécurité et sélecteur (ADR 0006)

- **Date** : 2026-12-14 11:26
- **Branche** : features/18-traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de la mémoire |
| dev-symfony | sonnet | Routage `/{_locale}`, redirection négociée de `/`, `access_control` préfixé, `OrderTrackingUrlGenerator` indépendant de la requête, sélecteur de langue ; contrôles `curl`, lints, PHPStan, fixtures OK |
| testeur | sonnet | Préfixe `/fr` dans 14 fichiers de tests existants ; 19 nouveaux tests (localisation, sécurité, sélecteur, URL signée re-signée, générateur hors requête) ; aucun bug de production |
| verificateur | haiku | OK : 616 tests / 2304 assertions, lint conteneur/Twig/YAML, PHPStan niveau 8, PHP-CS-Fixer |

**Échecs et reprises** : aucun (les 117 échecs intermédiaires après `dev-symfony` étaient attendus : URL de tests non préfixées).

## Fichier(s) modifié(s)

- `config/routes.yaml` — modifié
- `config/routes/ux_live_component.yaml` — modifié
- `config/services.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `src/Controller/LocaleRedirectController.php` — créé
- `src/Service/Checkout/OrderTrackingUrlGenerator.php` — modifié
- `src/Twig/LocaleSwitcherExtension.php` — créé
- `templates/_partials/locale_switcher.html.twig` — créé
- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Functional/Controller/LocalisationTest.php` — créé
- `tests/Integration/Service/Checkout/OrderTrackingUrlGeneratorTest.php` — créé
- `tests/Functional/Admin/AccesAdminTest.php` — modifié
- `tests/Functional/Admin/CommandeAdminTest.php` — modifié
- `tests/Functional/Admin/LocaleFrancaiseTest.php` — modifié
- `tests/Functional/Controller/AuthentificationTest.php` — modifié
- `tests/Functional/Controller/CartTest.php` — modifié
- `tests/Functional/Controller/CatalogueRechercheTest.php` — modifié
- `tests/Functional/Controller/CatalogueTest.php` — modifié
- `tests/Functional/Controller/CheckoutTest.php` — modifié
- `tests/Functional/Controller/LayoutDesignTest.php` — modifié
- `tests/Functional/Controller/PaiementDesactiveTest.php` — modifié
- `tests/Functional/Controller/PaiementTest.php` — modifié
- `tests/Functional/CorrectifsAuditEtape12Test.php` — modifié
- `tests/Integration/EventSubscriber/OrderPaidSubscriberTest.php` — modifié
- `tests/Integration/Payment/PaymentProcessorTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_11-26_Traduction-lot-1-routage-locale.md` — créé

## Résumé des changements

- Front public sous `/{_locale}` (`fr|en`, paramètre `app.locale_requirement`), sans défaut ; `/fr/` → 301 `/fr` ; `/admin`, `/media/cache`, `/_wdt`, `/_profiler`, `/_error` non préfixés ; composants Live sous `/{_locale}/_components` (défaut `fr`).
- `/` → 302 vers `/fr` ou `/en` selon `Accept-Language` (repli `fr`, `Vary`, aucune session) par `LocaleRedirectController` (route `app_root` en YAML).
- `access_control` `^/(?:fr|en)/compte` (sans quoi `/compte` n'aurait plus été protégé).
- `OrderTrackingUrlGenerator::generate(Order, ?string $locale, ?\DateTimeImmutable $expiresAt)` : `_locale` explicite, fonctionne hors requête (fixtures CLI).
- Sélecteur FR/EN (`locale_alternates()`) : query string conservée, page signée re-signée avec la même expiration, `aria-current`, `data-turbo="false"`, zéro JS ; `<html lang>` dynamique et liens `hreflang` + `x-default`.
- Textes encore en français en dur (lots 2 à 5 à venir).

## Raison

Lot 1 de l'ADR 0006 (traduction anglaise de l'interface, choix utilisateur du 2026-12-14).

## Vérification

`verificateur` : **OK** — 616 tests, 2304 assertions ; `lint:container`, `lint:twig`, `lint:yaml`, PHPStan niveau 8 et PHP-CS-Fixer sans erreur.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
feat: préfixe de locale /fr et /en, redirection de la racine et sélecteur de langue (ADR 0006, lot 1)
```
