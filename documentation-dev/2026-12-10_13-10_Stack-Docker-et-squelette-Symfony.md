# Stack Docker de dev et squelette Symfony 7.4 LTS (étapes 1 et 2)

- **Date** : 2026-12-10 13:10
- **Branche** : featutes/04-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | constat que l'étape 1 manquait et que `docker` n'était pas dans le `PATH` (Docker Desktop présent dans `~/.docker/bin`), orchestration, arrêt de la stack `ecommerce-sandbox` sur accord de l'utilisateur, rédaction de la fiche |
| devops | sonnet | étape 1 : `compose.yaml` (5 services) et `docker/` ; stack validée sur des ports décalés puis arrêtée |
| dev-symfony | sonnet | étape 2 : squelette Symfony 7.4.25 `webapp` généré dans le conteneur `php`, `.env` configuré (MariaDB, Mailpit) |
| verificateur | haiku | lints et PHPUnit : OK |

**Échecs et reprises** :
- `devops` : premier build en échec (`docker-php-ext-install opcache`, OPcache est intégré à PHP 8.5), corrigé en retirant l'extension de la liste.
- `devops` : premier `up` en échec, car une autre stack Compose (`ecommerce-sandbox`, autre copie du projet) occupait les ports 8000/8080/8025/3306. La stack a été validée sur des ports décalés. La session principale a ensuite arrêté `ecommerce-sandbox` (`docker compose -p ecommerce-sandbox stop`, sans suppression) et relancé cette stack sur les ports par défaut.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé
- `.gitignore` — modifié
- `.env` — créé
- `.env.dev` — créé
- `.env.test` — créé
- `.editorconfig` — créé
- `composer.json` — créé
- `composer.lock` — créé
- `symfony.lock` — créé
- `importmap.php` — créé
- `phpunit.dist.xml` — créé
- `src/Kernel.php` — créé (avec `declare(strict_types=1);`)
- `public/index.php` — créé (avec `declare(strict_types=1);`)
- `assets/`, `bin/`, `config/`, `migrations/`, `templates/`, `tests/`, `translations/` — créés (squelette `webapp` généré)
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-10_13-10_Stack-Docker-et-squelette-Symfony.md` — créé

## Résumé des changements

- Stack Docker : `nginx` 1.27-alpine (port 8000), `php` 8.5-fpm (PHP 8.5.13, Composer 2.11.3, extensions intl, pdo_mysql, gd, zip, OPcache intégré, utilisateur non-root `app`), `database` MariaDB 11.4.14 (volume `database_data`, healthcheck), `phpmyadmin` (port 8080), `mailer` Mailpit (port 8025, SMTP interne `mailer:1025`). Les ports peuvent être changés par variables (`NGINX_PORT`, `PMA_PORT`, `MAILPIT_PORT`, `DB_PORT`). Le projet est monté dans `/var/www/app`.
- Squelette Symfony 7.4.25 LTS `webapp` créé dans `/tmp` du conteneur, puis copié à la racine sans écraser les fichiers existants. La recette Docker de Flex est désactivée (`extra.symfony.docker: false`) : notre `compose.yaml` fait foi.
- `.env` : `DATABASE_URL=mysql://app:app@database:3306/app?serverVersion=11.4.14-MariaDB&charset=utf8mb4` et `MAILER_DSN=smtp://mailer:1025` (identifiants de dev uniquement).
- `APP_SECRET` : vide dans `.env`. `.env.dev` contient un placeholder explicite réservé au dev. En production, le fournir par variable d'environnement ou par les secrets Symfony.
- Pas de `.env.local`, car inutile. Il est ignoré par git.

## Raison

Étapes 1 et 2 de `PLAN.md` : disposer de l'environnement d'exécution conteneurisé et du squelette Symfony avant d'installer les bundles (étape 3).

## Vérification

`verificateur` : **OK**. `lint:container`, `lint:twig` (1 fichier) et `lint:yaml` (24 fichiers) passent. PHPUnit 13.5.2 renvoie « No tests executed », ce qui est normal puisqu'il n'y a encore aucun test. `docker compose ps` : 5 services Up, database healthy. `http://localhost:8000` répond 404 avec la page « Welcome to Symfony! », comme attendu tant qu'aucune route n'existe. À noter : `declare(strict_types=1);` est absent de 4 fichiers générés (`config/reference.php`, `config/bundles.php`, `config/preload.php`, `tests/bootstrap.php`). Ces fichiers sont laissés tels quels : `bundles.php` et `reference.php` sont régénérés par Flex et Symfony.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions ».

## Message de commit proposé

```
feat: stack Docker de dev et squelette Symfony 7.4 LTS (webapp)
```
