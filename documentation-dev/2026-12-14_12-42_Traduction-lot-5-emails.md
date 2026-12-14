# Traduction — lot 5 : emails transactionnels (ADR 0006)

- **Date** : 2026-12-14 12:42
- **Branche** : features/18-traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de la mémoire |
| dev-symfony | sonnet | Domaine `emails` rempli ; confirmation de paiement dans la locale courante ; email d'expédition bilingue FR + EN (partiel inclus deux fois, liens de suivi `/fr` et `/en`) ; fixtures et Mailpit contrôlés ; 721 tests verts |
| testeur | sonnet | 12 nouveaux tests : paiement réel depuis `/en` et `/fr` (invité et client), hors requête, expédition admin bilingue (ordre, `lang`, liens valides, même expiration), échappement de la référence, du nom et du produit ; aucun bug de production |
| verificateur | haiku | OK : 733 tests / 4225 assertions, lints, `debug:translation en --only-missing` vide pour `messages` et `emails`, PHPStan niveau 8, PHP-CS-Fixer |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `translations/emails+intl-icu.fr.yaml` — modifié
- `translations/emails+intl-icu.en.yaml` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_confirmation.txt.twig` — modifié
- `templates/emails/order_shipped.html.twig` — modifié
- `templates/emails/order_shipped.txt.twig` — modifié
- `templates/emails/_order_shipped_part.html.twig` — créé
- `templates/emails/_order_shipped_part.txt.twig` — créé
- `src/EventSubscriber/OrderPaidSubscriber.php` — modifié
- `src/EventSubscriber/OrderShippedSubscriber.php` — modifié
- `tests/Functional/Controller/EmailConfirmationTraduitTest.php` — créé
- `tests/Functional/Admin/EmailExpeditionBilingueTest.php` — créé
- `tests/Integration/Mail/EmailsReferenceEchappeeTest.php` — créé
- `tests/Integration/EventSubscriber/OrderPaidSubscriberTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_12-42_Traduction-lot-5-emails.md` — créé

## Résumé des changements

- Confirmation de paiement : `TemplatedEmail::locale()` = locale courante (`fr` en CLI/fixtures), sujet traduit avec locale explicite, lien de suivi invité dans cette locale.
- Expédition (depuis l'admin, après commit, mécanique `sendPending()` inchangée) : un seul message bilingue, sujet « Votre commande X a été expédiée / Your order X has been shipped », partie fr puis partie en (`<div lang>`), liens de suivi invité `/fr/…` et `/en/…` signés avec la même expiration ; aucun lien pour un client connecté.
- Dans les partiels, domaine `'emails'` passé explicitement à `|trans` (`trans_default_domain` ignoré quand le domaine est fourni) ; phrase d'intro en `|raw` avec la seule référence échappée par `|e` (prouvé par test).
- Noms de produits en français dans la partie anglaise (snapshots `OrderItem`, voulu).

## Raison

Lot 5 de l'ADR 0006 ; email d'expédition bilingue choisi par l'utilisateur (2026-12-14), la langue du client n'étant pas stockée (aucune migration).

## Vérification

`verificateur` : **OK** — 733 tests, 4225 assertions ; `lint:container`, `lint:twig`, `lint:yaml`, `lint:translations`, `debug:translation en --only-missing` (`messages`, `emails`) vides, PHPStan niveau 8 et PHP-CS-Fixer sans erreur.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « À faire » mis à jour.

## Message de commit proposé

```
feat: emails traduits, confirmation selon la locale et expédition bilingue FR + EN (ADR 0006, lot 5)
```
