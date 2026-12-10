# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-10** — Branche `featutes/04-symfony`. Étapes 1 et 2 de `PLAN.md` faites (non committées) : stack Docker (`compose.yaml`, `docker/` : nginx, php 8.5.13-fpm, MariaDB 11.4.14, phpMyAdmin, Mailpit) et squelette Symfony 7.4.25 LTS `webapp` (`.env` : MariaDB + Mailpit). Lints OK, aucun test. Poste macOS : Docker Desktop, CLI dans `~/.docker/bin`, ajoutée au `PATH` via `~/.zshrc`. Une autre stack `ecommerce-sandbox` (autre copie du projet) utilise les mêmes ports : elle a été arrêtée (`docker compose -p ecommerce-sandbox start` pour la relancer). Prochaine étape : étape 3 (bundles) ; l'étape 0 (famille d'instruments, public cible) reste à trancher avant l'étape 4.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Recette Docker de Flex désactivée (`extra.symfony.docker: false`) : `compose.yaml` et `docker/` maintenus à la main font foi. `APP_SECRET` vide dans `.env`, placeholder de dev dans `.env.dev`, vraie valeur par variable d'environnement ou secrets Symfony hors dev (2026-12-10).

## Points ouverts

- Famille d'instruments de musique : **à définir** (`[VOTRE CHOIX]` dans le README) — ne pas inventer.
- Public cible : **à définir** — ne pas inventer.
- Langues étrangères de la future traduction : **à définir**.
