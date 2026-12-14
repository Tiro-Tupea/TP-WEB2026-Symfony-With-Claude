# Conception de la traduction anglaise (ADR 0006)

- **Date** : 2026-12-14 11:11
- **Branche** : features/17-correction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil des choix utilisateur (traduction d'abord, interface seulement, préfixe `/fr` `/en`), orchestration, rédaction de la fiche |
| architecte | opus | Lecture du routage, de la sécurité, des composants Live, des emails et des fixtures ; rédaction de l'ADR 0006 (proposé) et d'un plan en 6 lots ; aucun code |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0006-traduction-anglais.md` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_11-11_Conception-traduction-anglais.md` — créé

## Résumé des changements

- ADR 0006 : préfixe `/{_locale}` (`fr|en`) sur le front, `/admin` intact, racine `/` redirigée selon `Accept-Language` (défaut `fr`), composants Live sous `/{_locale}/_components`.
- Sécurité : `access_control` à réécrire en `^/(?:fr|en)/compte` (sinon `/compte` ne serait plus protégé).
- URL de suivi signée : `_locale` passé explicitement par `OrderTrackingUrlGenerator` (sinon les fixtures `payee()` échouent hors requête).
- Emails dans la locale de la requête via `TemplatedEmail::locale()`, sans migration.
- Domaines `messages`/`emails` (ICU) et `validators` en YAML ; enums en `TranslatableInterface` ; `|price` toujours en entiers, formaté selon la locale.
- Choix utilisateur reportés dans l’ADR (section emails, tests et § 10) et la mémoire : prix `en` en `€1,234.56`, racine `/` selon le navigateur, email d'expédition admin **bilingue FR + EN**.
- Plan en 6 lots : routage et sécurité, socle de traduction, gabarits, côté PHP, emails, clôture (vérification, audit, docs).

## Raison

Élément « Plus tard » de `PLAN.md` ; choix utilisateur du 2026-12-14 : anglais, interface seulement, préfixe d'URL, aucune migration.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

`.claude/MEMORY.md` : ligne « ADR 0006 » ajoutée dans « Décisions » (par `architecte`), complétée par la session principale avec les choix utilisateur.

## Message de commit proposé

```
docs: ADR 0006 traduction anglaise de l'interface (préfixe de locale)
```
