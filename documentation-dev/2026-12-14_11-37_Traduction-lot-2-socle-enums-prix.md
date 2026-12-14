# Traduction — lot 2 : socle de traduction, enums traduisibles, prix selon la locale (ADR 0006)

- **Date** : 2026-12-14 11:37
- **Branche** : features/18-traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de la mémoire |
| dev-symfony | sonnet | Catalogues fr/en (`messages`, `emails` ICU ; `validators`), `TranslatableInterface` sur `OrderStatus`, `CatalogueSort`, `VatRate` (`label()` conservé), `PriceExtension` selon la locale ; 616 tests verts |
| testeur | sonnet | 50 nouveaux tests : prix `en`/`fr`, rendu Twig avec le vrai `LocaleSwitcher`, traductions des enums, parité des catalogues YAML, garde `security`, garde de validité ICU ; aucun bug de production |
| verificateur | haiku | OK : 666 tests / 2469 assertions, lint conteneur/Twig/YAML/traductions, PHPStan niveau 8, PHP-CS-Fixer |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `translations/messages+intl-icu.fr.yaml` — créé
- `translations/messages+intl-icu.en.yaml` — créé
- `translations/emails+intl-icu.fr.yaml` — créé
- `translations/emails+intl-icu.en.yaml` — créé
- `translations/validators.fr.yaml` — créé
- `translations/validators.en.yaml` — créé
- `src/Enum/OrderStatus.php` — modifié
- `src/Enum/CatalogueSort.php` — modifié
- `src/Enum/VatRate.php` — modifié
- `src/Twig/PriceExtension.php` — modifié
- `tests/Unit/Twig/PriceExtensionTest.php` — modifié
- `tests/Integration/Twig/PriceExtensionLocaleTest.php` — créé
- `tests/Integration/Translation/EnumsTraductionTest.php` — créé
- `tests/Integration/Translation/CataloguesTraductionTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_11-37_Traduction-lot-2-socle-enums-prix.md` — créé

## Résumé des changements

- Catalogues à clés sémantiques : `enum.order_status.*`, `enum.catalogue_sort.*`, `enum.vat_rate.*` (clés `'2100'`, `'1200'`, `'600'`, `'0'`), `format.datetime` (pas encore utilisé) ; domaines `emails` et `validators` en squelettes vides (lots 4 et 5).
- Enums : `trans(TranslatorInterface, ?string $locale)` sur les clés ci-dessus ; fr identique à `label()`, qui reste utilisé par l'admin et (jusqu'au lot 3) par les gabarits.
- `|price` : entiers uniquement ; `fr` `1 234,56 €` inchangé, `en` `€1,234.56` (négatif `-€1,234.56`), locale courante via `LocaleSwitcher` ou paramètre `locale` explicite.
- `security.fr.yaml` seul (Symfony fournit l'anglais) : test de garde.

## Raison

Lot 2 de l'ADR 0006 ; format monétaire anglais `€1,234.56` choisi par l'utilisateur (2026-12-14).

## Vérification

`verificateur` : **OK** — 666 tests, 2469 assertions ; `lint:container`, `lint:twig`, `lint:yaml`, `lint:translations`, PHPStan niveau 8 et PHP-CS-Fixer sans erreur.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « À faire » mis à jour.

## Message de commit proposé

```
feat: socle de traduction fr/en, enums traduisibles et prix selon la locale (ADR 0006, lot 2)
```
