# Étape 1 — Stack Docker de dev

- **Date** : 2026-12-10 12:47
- **Branche** : feature/03-docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, relecture, lancement de la stack, corrections du Dockerfile, contrôles manuels, rédaction de la fiche |
| devops | sonnet | Création de `compose.yaml` et du dossier `docker/` ; `docker compose config` OK ; build non testé (Docker Desktop arrêté) |
| verificateur | haiku | Non exécutable : `bin/console` absent (squelette Symfony prévu à l'étape 2), aucune commande lancée |

**Échecs et reprises** : premier `docker compose up -d --build` en échec (`docker-php-ext-install opcache` : `cp: cannot stat 'modules/*'`), OPcache étant intégré à PHP depuis la 8.5 ; corrigé par la session principale (retrait d'`opcache` de la liste), build réussi au second essai. Conteneur `php` exécuté en root : ajout de `USER app` par la session principale.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/conf.d/zz-dev.ini` — créé
- `docker/nginx/default.conf` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-10_12-47_Stack-Docker-de-dev.md` — créé

## Résumé des changements

- `compose.yaml` (projet `ecommerce-sandbox`) : `nginx` (1.27-alpine, port 8000), `php` (build local, UID/GID paramétrables, `DATABASE_URL` et `MAILER_DSN` de dev), `database` (MariaDB 11.4, port 3306, volume nommé `database_data`, healthcheck `--connect --innodb_initialized`), `phpmyadmin` (port 8080), `mailer` (Mailpit, ports 8025 et 1025). Identifiants de dev par défaut (`app`/`app`, root `root`) surchargeables par variables d'environnement.
- `docker/php/Dockerfile` : `php:8.5-fpm`, extensions `intl`, `pdo_mysql`, `gd` (freetype, jpeg, webp), `zip` ; OPcache intégré ; Composer 2 ; utilisateur non-root `app` (php-fpm et `docker compose exec` sous cet utilisateur).
- `docker/php/conf.d/zz-dev.ini` : memory_limit 512M, uploads 16M / post 20M, Europe/Brussels, OPcache avec revalidation immédiate.
- `docker/nginx/default.conf` : vhost Symfony (`public/`, front controller `index.php`, `fastcgi_pass php:9000`), `/uploads/` servi directement, autres `.php` en 404, `client_max_body_size 20M`.
- `PLAN.md` : cases de l'étape 1 cochées. `.claude/MEMORY.md` : point de reprise et « À faire » mis à jour.

## Raison

Étape 1 de `PLAN.md` : disposer de la stack Docker de dev (séparation nginx / php-fpm) avant de générer le squelette Symfony à l'étape 2.

## Vérification

- `verificateur` : **non exécutable** (attendu tant que `bin/console` n'existe pas — à revérifier à l'étape 2).
- Contrôles manuels de la session principale :
  - `docker compose config -q` : OK.
  - `docker compose ps` : 5 services Up, `database` et `mailer` healthy.
  - PHP 8.5.13, modules `intl`, `pdo_mysql`, `gd`, `zip`, `Zend OPcache` présents ; Composer 2.11.3 ; `id` = `app` (uid 1000).
  - HTTP : 8080 → 200, 8025 → 200, 8000 → 404 (attendu sans `public/`).
  - Chaîne Nginx → php-fpm testée avec un `public/index.php` temporaire (supprimé) : « php-fpm OK 8.5.13 », route quelconque → 200.
  - Connexion PDO depuis `php` vers `database` : OK (MariaDB 11.4.14).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire ».

## Message de commit proposé

```
feat: ajout de la stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
