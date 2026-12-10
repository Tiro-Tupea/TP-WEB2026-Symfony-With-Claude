# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-10** — Branche `features/05-bundle` (fusion `--ff-only` de `featutes/04-symfony` : étapes 1 et 2 committées). Étape 3 faite (non committée) : bundles installés (Vich 3.0, Liip 2.19 driver gd, EasyAdmin 5.10, UX Twig/Live components 3.8, Turbo, Workflow 7.4, fixtures + Foundry en dev), configuration minimale Vich (`products` → `public/uploads/products`) et Liip (filtre `product_thumbnail`). Lints OK, aucun test, `/` en 404 (aucune route). Poste macOS : CLI Docker dans `~/.docker/bin` (absente du `PATH` des sessions Claude Code : préfixer les commandes). Étape 0 terminée : famille d'instruments (instruments à vent), public cible (passionnés d'instruments à vent) et langue de traduction (anglais) tranchés. Prochaine étape : étape 4 (modèle de données).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Recette Docker de Flex désactivée (`extra.symfony.docker: false`) : `compose.yaml` et `docker/` maintenus à la main font foi. `APP_SECRET` vide dans `.env`, placeholder de dev dans `.env.dev`, vraie valeur par variable d'environnement ou secrets Symfony hors dev (2026-12-10).
- Famille d'instruments : **instruments à vent** ; public cible : **passionnés d'instruments à vent** ; langue de traduction : **anglais** (2026-12-10).
- LiipImagine : driver `gd` (imagick absent de l'image PHP) (2026-12-10).

## Points ouverts

- Aucun pour l'instant.
