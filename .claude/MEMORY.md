# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-10** — Branche `feature/03-docker`. Étapes 0 et 1 de `PLAN.md` terminées. Stack Docker de dev en place et vérifiée (`compose.yaml`, `docker/php/`, `docker/nginx/`) : 5 services up, PHP 8.5.13 (intl, pdo_mysql, gd, zip, OPcache intégré), Composer 2, conteneur `php` sous l'utilisateur non-root `app`, connexion PDO vers MariaDB 11.4 OK. Pièges notés : ne pas installer `opcache` via `docker-php-ext-install` (intégré à PHP 8.5) ; sur le poste macOS, `docker` est dans `~/.docker/bin` (pas dans le PATH par défaut). Pas encore de squelette Symfony (port 8000 → 404 attendu), donc `verificateur` « non exécutable ». Prochaine étape : étape 2 (squelette Symfony 7.4 `--webapp` dans le conteneur `php`, agent `dev-symfony`), puis revérifier la stack avec `verificateur`.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments de musique : instruments à vent (2026-12-10).
- Public cible : passionnés de musique et d'instruments à vent (2026-12-10).
- Langues étrangères de la future traduction : anglais (2026-12-10).

## Points ouverts

- Aucun.
